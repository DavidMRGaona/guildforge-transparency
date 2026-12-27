<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\Association\Grants\DTOs\ReceivedGrantDTO;
use App\Application\Association\Grants\DTOs\ReceivedGrantsResultDTO;
use App\Application\Association\Grants\Enums\ReceivedGrantsOutcome;
use App\Application\Association\Grants\Services\ReceivedGrantsInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Transparency\Application\DTOs\GrantOffersDTO;
use Modules\Transparency\Application\DTOs\GrantRefreshDTO;
use Modules\Transparency\Application\DTOs\GrantTextsDTO;
use Modules\Transparency\Application\DTOs\ReceivedByHandDTO;
use Modules\Transparency\Application\DTOs\ReceivedSeenDTO;
use Modules\Transparency\Application\Services\FollowedGrantsInterface;
use Modules\Transparency\Domain\Enums\GrantFollowRefusal;
use Modules\Transparency\Domain\Exceptions\GrantFollowRefusedException;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;

/**
 * Bound per request or job, so the panel asks the treasury once per page.
 */
final class FollowedGrants implements FollowedGrantsInterface
{
    private ?ReceivedGrantsResultDTO $read = null;

    /** @var list<string>|null the ones of the treasury already in the portal, read once until one changes here */
    private ?array $followed = null;

    public function __construct(private readonly ReceivedGrantsInterface $received) {}

    public function offers(): GrantOffersDTO
    {
        $read = $this->read();

        if (! $read->isRead()) {
            return new GrantOffersDTO($read->outcome, []);
        }

        $followed = $this->followed ??= array_values(GrantModel::query()->where('source_module', $read->module)->pluck('source_grant_id')->all());
        $offered = array_filter($read->grants, static fn (ReceivedGrantDTO $grant): bool => ! in_array($grant->id, $followed, true));
        usort($offered, static fn (ReceivedGrantDTO $a, ReceivedGrantDTO $b): int => [$b->awardedOn, $a->grantor] <=> [$a->awardedOn, $b->grantor]);

        return new GrantOffersDTO($read->outcome, $offered);
    }

    public function similarTo(string $grantId): array
    {
        $offered = $this->read()->find($grantId);

        if (! $offered instanceof ReceivedGrantDTO) {
            return [];
        }

        // Compared here and not in the query: lower case means one thing or another in each database
        $similar = GrantModel::query()->whereNull('source_module')->orderByDesc('year')->orderBy('id')->get()
            ->filter(fn (GrantModel $grant): bool => $grant->awarded_cents === $offered->awardedCents
                || ($grant->year === (int) substr($offered->awardedOn, 0, 4) && $this->sameName($grant->grantor, $offered->grantor)));

        return array_values($similar->map(static fn (GrantModel $grant): string => $grant->purpose.' ('.$grant->year.')')->all());
    }

    public function add(string $grantId, GrantTextsDTO $texts, ?ReceivedByHandDTO $received = null): void
    {
        [$module, $offered] = $this->offered($grantId);

        $this->follow($module, $offered, (new GrantModel)->fill([
            'grantor' => $texts->grantor,
            'purpose' => $texts->purpose,
            'year' => $texts->year,
        ]), $received);
    }

    public function link(string $recordId, string $grantId, ReceivedSeenDTO $seen, ?ReceivedByHandDTO $received = null): void
    {
        [$module, $offered] = $this->offered($grantId);

        DB::transaction(function () use ($recordId, $module, $offered, $seen, $received): void {
            $record = GrantModel::query()->whereKey($recordId)->whereNull('source_module')->lockForUpdate()->first()
                ?? throw new GrantFollowRefusedException(GrantFollowRefusal::RecordChanged);

            // Written while the dialog was open: nobody chose to lose it
            if ($record->received_cents !== $seen->here) {
                throw new GrantFollowRefusedException(GrantFollowRefusal::RecordChanged);
            }

            // Nor to a treasury that says less than they saw, or that they never saw
            $lost = ! $received instanceof ReceivedByHandDTO && $offered->receivedCents < (int) $record->received_cents;
            if ($lost && ($seen->treasury === null || $offered->receivedCents < $seen->treasury)) {
                throw new GrantFollowRefusedException(GrantFollowRefusal::ReceivesLess);
            }

            $this->follow($module, $offered, $record, $received);
        });
    }

    public function unlink(string $recordId, bool $withdrawnSeen): void
    {
        DB::transaction(static function () use ($recordId, $withdrawnSeen): void {
            $record = GrantModel::query()->whereKey($recordId)->lockForUpdate()->first();

            if (! $record instanceof GrantModel || ($record->source_withdrawn_at instanceof Carbon && ! $withdrawnSeen)) {
                throw new GrantFollowRefusedException(GrantFollowRefusal::RecordChanged);
            }

            $record->forceFill([
                'source_module' => null,
                'source_grant_id' => null,
                'source_read_at' => null,
                'source_withdrawn_at' => null,
                'received_by_hand' => false,
            ])->save();
        });
        $this->followed = null;
    }

    public function anyFollowed(): bool
    {
        return GrantModel::query()->whereNotNull('source_module')->exists();
    }

    public function refresh(): GrantRefreshDTO
    {
        if (! $this->anyFollowed()) {
            return new GrantRefreshDTO(ReceivedGrantsOutcome::Read);
        }

        // Always asked again: whoever wants the amounts up to date does not want the ones read before
        $read = $this->read = $this->received->current();

        if (! $read->isRead()) {
            return new GrantRefreshDTO($read->outcome);
        }

        $changed = 0;
        foreach (GrantModel::query()->where('source_module', $read->module)->pluck('id')->all() as $id) {
            $changed += (int) $this->refreshOne($id, $read);
        }

        return new GrantRefreshDTO($read->outcome, $changed);
    }

    /**
     * @return bool whether what the portal shows of it changed
     */
    private function refreshOne(string $id, ReceivedGrantsResultDTO $read): bool
    {
        return DB::transaction(function () use ($id, $read): bool {
            // Nobody may have taken it back or linked it to another one meanwhile
            $record = GrantModel::query()->whereKey($id)->where('source_module', $read->module)->lockForUpdate()->first();

            if (! $record instanceof GrantModel) {
                return false;
            }

            $grant = $read->find((string) $record->source_grant_id);
            $wasWithdrawn = $record->source_withdrawn_at instanceof Carbon;

            if ($grant instanceof ReceivedGrantDTO) {
                $this->takeAmounts($record, $grant);
            }

            $record->source_withdrawn_at = $grant instanceof ReceivedGrantDTO ? null : ($record->source_withdrawn_at ?? Carbon::now());
            $record->source_read_at = Carbon::now();
            $changed = $wasWithdrawn !== $record->source_withdrawn_at instanceof Carbon || $record->isDirty(GrantModel::AMOUNTS);
            $record->save();

            return $changed;
        });
    }

    /**
     * @return array{string, ReceivedGrantDTO} the module that gives it, and the grant
     */
    private function offered(string $grantId): array
    {
        $read = $this->read();

        if (! $read->isRead() || $read->module === null) {
            throw new GrantFollowRefusedException(GrantFollowRefusal::Unreadable);
        }

        return [$read->module, $read->find($grantId) ?? throw new GrantFollowRefusedException(GrantFollowRefusal::NotOffered)];
    }

    private function follow(string $module, ReceivedGrantDTO $grant, GrantModel $record, ?ReceivedByHandDTO $received): void
    {
        $record->received_by_hand = $received instanceof ReceivedByHandDTO;
        $record->received_cents = $received?->cents;
        $this->takeAmounts($record, $grant);
        $record->source_module = $module;
        $record->source_grant_id = $grant->id;
        $record->source_read_at = Carbon::now();

        $this->followed = null;

        try {
            // A savepoint of its own: PostgreSQL gives up on a transaction with an error in it
            DB::transaction(static fn (): bool => $record->save());
        } catch (UniqueConstraintViolationException) {
            throw new GrantFollowRefusedException(GrantFollowRefusal::AlreadyFollowed);
        }
    }

    private function takeAmounts(GrantModel $record, ReceivedGrantDTO $grant): void
    {
        $record->awarded_cents = $grant->awardedCents;
        $record->returned_cents = $grant->returnedCents;

        if (! $record->received_by_hand) {
            $record->received_cents = $grant->receivedCents;
        }
    }

    private function read(): ReceivedGrantsResultDTO
    {
        return $this->read ??= $this->received->current();
    }

    private function sameName(string $one, string $other): bool
    {
        return mb_strtolower(trim($one)) === mb_strtolower(trim($other));
    }
}
