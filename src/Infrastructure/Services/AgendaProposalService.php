<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Application\SiteNotifications\Services\SiteNotificationServiceInterface;
use App\Infrastructure\Authorization\Services\PermissionHolderFinder;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\DTOs\NextProposalAssemblyDTO;
use Modules\Transparency\Application\DTOs\OwnAgendaProposalDTO;
use Modules\Transparency\Application\DTOs\ProposalAssemblyDTO;
use Modules\Transparency\Application\Services\AgendaProposalServiceInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\ProposalStatus;
use Modules\Transparency\Domain\ProposalRules;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Notifications\AgendaItemProposedNotification;
use Modules\Transparency\Notifications\AgendaProposalClosedNotification;
use Modules\Transparency\TransparencyServiceProvider;
use Throwable;

final readonly class AgendaProposalService implements AgendaProposalServiceInterface
{
    /** The portal lists the member's latest proposals only */
    private const int OWN_LIMIT = 50;

    public function __construct(
        private PortalSettingsInterface $settings,
        private ImpersonationContextInterface $impersonation,
        private PermissionHolderFinder $holders,
        private TimezoneServiceInterface $timezone,
        private SiteNotificationServiceInterface $notices,
        private UpdateDay $updateDay,
    ) {}

    public function nextAssembly(): ?NextProposalAssemblyDTO
    {
        $next = $this->nextCalled();

        return $next instanceof AssemblyModel ? new NextProposalAssemblyDTO(
            assembly: $this->named($next),
            until: $next->proposals_until?->format('Y-m-d'),
            open: $this->takesProposals($next),
        ) : null;
    }

    public function submit(string $userId, string $point, string $reason): OwnAgendaProposalDTO
    {
        $what = ProposalRules::point($point);
        $why = ProposalRules::reason($reason);

        if ($what === '' || $why === '') {
            throw new InvalidArgumentException('A proposal needs the item and the reason for it.');
        }

        $proposal = DB::transaction(function () use ($userId, $what, $why): AgendaProposalModel {
            // Held until it is saved, so the assembly it names cannot go meanwhile
            $next = $this->nextCalled(lock: true);
            $assembly = $next instanceof AssemblyModel && $this->takesProposals($next) ? $next : null;

            return AgendaProposalModel::query()->create([
                'user_id' => $userId,
                'point' => $what,
                'reason' => $why,
                'assembly_id' => $assembly?->id,
                'assembly_kind' => $assembly?->kind,
                'assembly_held_at' => $assembly?->held_at,
                'assembly_status' => $assembly?->status,
                'status' => ProposalStatus::Pending,
            ]);
        });

        $this->tellTheBoard($proposal);

        return $this->toOwn($proposal);
    }

    public function close(string $proposalId, string $actorId, ProposalStatus $outcome, string $response): bool
    {
        if (! $outcome->isClosed()) {
            throw new InvalidArgumentException('A proposal is closed as accepted or rejected.');
        }

        $answer = ProposalRules::response($response);

        if ($answer === '') {
            throw new InvalidArgumentException('A proposal is closed with a written answer.');
        }

        // One conditional update: of two people closing it at once, only one wins
        $closed = AgendaProposalModel::query()
            ->whereKey($proposalId)
            ->where('status', ProposalStatus::Pending->value)
            ->update([
                'status' => $outcome->value,
                'response' => $answer,
                'closed_by' => $actorId,
                'closed_at' => Date::now(),
                'updated_at' => Date::now(),
            ]);

        if ($closed === 0) {
            return false;
        }

        $this->resolveBoardNotices($proposalId);

        $proposal = AgendaProposalModel::query()->find($proposalId);

        if ($proposal instanceof AgendaProposalModel) {
            $this->tellTheAuthor($proposal);
        }

        return true;
    }

    public function ownProposals(string $userId): array
    {
        return array_values(AgendaProposalModel::query()
            ->with('assembly')
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::OWN_LIMIT)
            ->get()
            ->map($this->toOwn(...))
            ->all());
    }

    public function hasProposed(string $userId): bool
    {
        return AgendaProposalModel::query()->where('user_id', $userId)->exists();
    }

    public function pendingCount(): int
    {
        return AgendaProposalModel::query()->where('status', ProposalStatus::Pending->value)->count();
    }

    /**
     * The first assembly called that has not started; of two on the same day, the one held first
     */
    private function nextCalled(bool $lock = false): ?AssemblyModel
    {
        if (! $this->settings->shows(PortalBlock::Assembly)) {
            return null;
        }

        return AssemblyModel::query()
            ->where('status', AssemblyStatus::Called->value)
            ->where('held_at', '>', $this->timezone->toStorage(Date::now()))
            ->orderBy('held_at')
            ->orderBy('id')
            ->when($lock, static fn ($query) => $query->sharedLock())
            ->first();
    }

    /** Until its last day is over in the display zone or, without one, until it starts */
    private function takesProposals(AssemblyModel $assembly): bool
    {
        $until = $assembly->proposals_until?->format('Y-m-d');

        return $until === null || $until >= $this->timezone->today()->format('Y-m-d');
    }

    private function named(AssemblyModel $assembly, bool $calledOff = false): ProposalAssemblyDTO
    {
        return new ProposalAssemblyDTO(
            name: Str::lcfirst($assembly->kind->title()),
            day: $this->timezone->toDisplay($assembly->held_at)->format('Y-m-d'),
            calledOff: $calledOff,
        );
    }

    /**
     * With the next assembly hidden from the portal its name and date are not told here either: it
     * may be one members have not been told of, or its date may have changed since.
     */
    private function toOwn(AgendaProposalModel $proposal): OwnAgendaProposalDTO
    {
        $shown = $this->settings->shows(PortalBlock::Assembly);
        $assembly = $shown ? $proposal->intendedAssembly() : null;

        return new OwnAgendaProposalDTO(
            id: $proposal->id,
            point: $proposal->point,
            reason: $proposal->reason,
            status: $proposal->status->value,
            response: $proposal->response,
            assembly: $assembly instanceof AssemblyModel ? $this->named($assembly, $proposal->isAssemblyCalledOff()) : null,
            forComing: $shown && ! $assembly instanceof AssemblyModel,
            createdOn: $proposal->created_at === null ? '' : $this->timezone->format($proposal->created_at, 'Y-m-d'),
            updatedOn: $this->updateDay->of($proposal->created_at, $proposal->closed_at),
        );
    }

    /**
     * Whoever else of the board had a notice about it: read, not deleted. After the change is saved;
     * a failure here never undoes the closing.
     */
    private function resolveBoardNotices(string $proposalId): void
    {
        try {
            $this->notices->resolveSubject(TransparencyServiceProvider::MAIL_PROPOSALS, TransparencyServiceProvider::SUBJECT_PROPOSAL, $proposalId);
        } catch (Throwable $exception) {
            $this->warn('Transparency: the notices of a closed proposal could not be marked as read', $proposalId, $exception);
        }
    }

    private function tellTheBoard(AgendaProposalModel $proposal): void
    {
        // Nothing leaves the database while somebody is impersonating, in either mode
        if ($this->impersonation->isActive()) {
            return;
        }

        try {
            // Whoever manages the portal is not told, by the bell nor by mail, of what they wrote themselves
            $recipients = $this->holders->usersWhoCan(TransparencyPermissions::MANAGE)
                ->reject(static fn (UserModel $holder): bool => $holder->id === $proposal->user_id);

            if ($recipients->isNotEmpty()) {
                Notification::send($recipients, AgendaItemProposedNotification::forProposal($proposal));
            }
        } catch (Throwable $exception) {
            // The proposal is saved: a failing notice never costs it
            $this->warn('Transparency: the board could not be told about a proposal', $proposal->id, $exception);
        }
    }

    private function tellTheAuthor(AgendaProposalModel $proposal): void
    {
        if ($this->impersonation->isActive()) {
            return;
        }

        try {
            $author = UserModel::query()->find($proposal->user_id);

            if ($author instanceof UserModel && $author->anonymized_at === null) {
                $author->notify(AgendaProposalClosedNotification::forProposal($proposal));
            }
        } catch (Throwable $exception) {
            $this->warn('Transparency: the author could not be told that a proposal was closed', $proposal->id, $exception);
        }
    }

    /** Only the class of what failed: never its message, which may hold what somebody wrote */
    private function warn(string $message, string $proposalId, Throwable $exception): void
    {
        Log::warning($message, ['proposal_id' => $proposalId, 'exception' => $exception::class]);
    }
}
