<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\PrivateFiles\Services\PrivateFileStoreInterface;
use App\Application\Services\TimezoneServiceInterface;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Transparency\Application\DTOs\RuleVersionChangesDTO;
use Modules\Transparency\Application\Services\PublicationNoticesInterface;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\AnnouncedThing;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Enums\RuleVersionRefusal;
use Modules\Transparency\Domain\Enums\RuleVersionStatus;
use Modules\Transparency\Domain\Exceptions\RuleVersionNotFoundException;
use Modules\Transparency\Domain\Exceptions\RuleVersionRefusedException;
use Modules\Transparency\Domain\Notices\Publication;
use Modules\Transparency\Domain\RuleCopyRules;
use Modules\Transparency\Domain\Rules\ParsedRuleText;
use Modules\Transparency\Domain\Rules\RuleTextParser;
use Modules\Transparency\Domain\ValueObjects\OneLineText;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleArticleModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;
use Modules\Transparency\Infrastructure\Search\RefreshRuleSearchDocuments;
use Throwable;

/**
 * Writes the versions of the rules in transactions. Status changes that touch another version of
 * the same kind (one in force, one proposed) lock every row of that kind first, so two people
 * acting at once cannot leave two; the unique columns `in_force_kind` and `proposed_kind` keep it
 * true for any other writer. "Today" is the display zone's.
 */
final readonly class RuleVersionService implements RuleVersionServiceInterface
{
    private const int NAME_MAX_LENGTH = 120;

    private const int INSERT_CHUNK = 100;

    public function __construct(
        private TimezoneServiceInterface $timezone,
        private PrivateFileStoreInterface $store,
        private PublicationNoticesInterface $notices,
    ) {}

    public function preview(string $text, RuleKind $kind): ParsedRuleText
    {
        return RuleTextParser::parse($text, $kind);
    }

    public function create(RuleKind $kind, string $name, string $text): string
    {
        $parsed = RuleTextParser::parse($text, $kind);

        return $this->unlessNameTaken(fn (): string => DB::transaction(function () use ($kind, $name, $text, $parsed): string {
            $this->assertNameFree($kind, $this->name($name), null);

            $version = RuleVersionModel::query()->create([
                'kind' => $kind,
                'status' => RuleVersionStatus::Draft,
                'name' => $this->name($name),
                'source_text' => $text,
            ]);
            $this->writeArticles($version->id, $parsed);

            return $version->id;
        }));
    }

    public function update(string $id, RuleVersionChangesDTO $changes): void
    {
        $parsed = null;

        $this->unlessNameTaken(fn () => DB::transaction(function () use ($id, $changes, &$parsed): void {
            [$version, $siblings] = $this->lockedWithItsKind($id);

            if ($changes->text !== null && $changes->text !== $version->source_text) {
                if (! $version->status->allowsTextChanges()) {
                    throw new RuleVersionRefusedException(RuleVersionRefusal::TextLocked);
                }
                $parsed = RuleTextParser::parse($changes->text, $version->kind);
                $version->source_text = $changes->text;
            }

            if ($version->status === RuleVersionStatus::Proposed) {
                $assemblyOn = $changes->assemblyOn ?? throw new RuleVersionRefusedException(RuleVersionRefusal::AssemblyDateMissing);
                $version->forceFill(['assembly_on' => $this->day($assemblyOn)]);
            } elseif ($version->status === RuleVersionStatus::InForce) {
                $approved = $this->setApproval($version, $changes->approvedOn, $changes->registeredOn);
                $this->assertNotBeforeARepealedVersion($approved, $siblings);
            } elseif ($version->status === RuleVersionStatus::Repealed) {
                $this->setRepealed($version, $changes->approvedOn, $changes->repealedOn, $changes->registeredOn);
                $this->assertBeforeTheVersionInForce($version, $siblings);
            }

            $name = $this->name($changes->name);
            $this->assertNameFree($version->kind, $name, $version->id);
            $version->name = $name;
            $version->save();

            if ($parsed instanceof ParsedRuleText) {
                RuleArticleModel::query()->where('version_id', $version->id)->delete();
                $this->writeArticles($version->id, $parsed);
            }
        }));
    }

    public function propose(string $id, DateTimeImmutable $assemblyOn, bool $silently = false): void
    {
        DB::transaction(function () use ($id, $assemblyOn, $silently): void {
            [$version, $siblings] = $this->lockedWithItsKind($id);
            $this->assertStatus($version, RuleVersionStatus::Draft);

            if (array_any($siblings, static fn (RuleVersionModel $other): bool => $other->status === RuleVersionStatus::Proposed)) {
                throw new RuleVersionRefusedException(RuleVersionRefusal::AnotherProposal);
            }

            $version->forceFill([
                'status' => RuleVersionStatus::Proposed,
                'proposed_kind' => $version->kind->value,
                'assembly_on' => $this->day($assemblyOn),
            ])->save();
            $this->notices->published(new Publication(AnnouncedThing::RuleProposal, $version->id), $silently);
        });
    }

    public function withdraw(string $id): void
    {
        DB::transaction(function () use ($id): void {
            $version = $this->locked($id);
            $this->assertStatus($version, RuleVersionStatus::Proposed);

            $version->forceFill(['status' => RuleVersionStatus::Draft, 'proposed_kind' => null, 'assembly_on' => null])->save();
            $this->notices->takenDown(new Publication(AnnouncedThing::RuleProposal, $version->id));
        });
    }

    public function bringIntoForce(string $id, DateTimeImmutable $approvedOn, ?DateTimeImmutable $registeredOn = null, bool $silently = false): ?string
    {
        return DB::transaction(function () use ($id, $approvedOn, $registeredOn, $silently): ?string {
            [$version, $siblings] = $this->lockedWithItsKind($id);
            $this->assertStatus($version, RuleVersionStatus::Draft, RuleVersionStatus::Proposed);

            $current = array_find($siblings, static fn (RuleVersionModel $other): bool => $other->status === RuleVersionStatus::InForce);
            $approved = $this->day($approvedOn);
            if ($current?->approved_on !== null && $current->approved_on->format('Y-m-d') > $approved) {
                throw new RuleVersionRefusedException(RuleVersionRefusal::OlderThanTheVersionInForce);
            }
            $this->setApproval($version, $approvedOn, $registeredOn);
            $this->assertNotBeforeARepealedVersion($approved, $siblings);

            // The unique column takes one at a time: the version in force leaves it first
            $current?->forceFill(['status' => RuleVersionStatus::Repealed, 'in_force_kind' => null, 'repealed_on' => $approved])->save();

            $version->forceFill([
                'status' => RuleVersionStatus::InForce,
                'in_force_kind' => $version->kind->value,
                'proposed_kind' => null,
                'assembly_on' => null,
            ])->save();
            $this->notices->published(new Publication(AnnouncedThing::RuleInForce, $version->id), $silently);

            return $current?->id;
        });
    }

    public function repeal(string $id, DateTimeImmutable $repealedOn): void
    {
        DB::transaction(function () use ($id, $repealedOn): void {
            $version = $this->locked($id);
            $this->assertStatus($version, RuleVersionStatus::InForce);
            $this->setRepealed($version, $version->approved_on, $repealedOn, $version->registered_on);

            $version->forceFill(['status' => RuleVersionStatus::Repealed, 'in_force_kind' => null])->save();
        });
    }

    public function recordAsRepealed(string $id, DateTimeImmutable $approvedOn, DateTimeImmutable $repealedOn, ?DateTimeImmutable $registeredOn = null): void
    {
        DB::transaction(function () use ($id, $approvedOn, $repealedOn, $registeredOn): void {
            [$version, $siblings] = $this->lockedWithItsKind($id);
            $this->assertStatus($version, RuleVersionStatus::Draft);
            $this->setRepealed($version, $approvedOn, $repealedOn, $registeredOn);
            $this->assertBeforeTheVersionInForce($version, $siblings);

            $version->forceFill(['status' => RuleVersionStatus::Repealed])->save();
        });
    }

    public function delete(string $id): void
    {
        DB::transaction(function () use ($id): void {
            $version = $this->locked($id);

            if (! $version->status->isDeletable()) {
                throw new RuleVersionRefusedException(RuleVersionRefusal::NotDeletable);
            }

            // Before anything goes: the search reads the anchors of the documents to forget
            RefreshRuleSearchDocuments::forgetVersion($version);

            $copy = $version->copy_path;
            RuleArticleModel::query()->where('version_id', $version->id)->delete();
            $version->delete();
            $this->notices->forget(
                new Publication(AnnouncedThing::RuleProposal, $version->id),
                new Publication(AnnouncedThing::RuleInForce, $version->id),
            );

            // Inside the transaction: when the store refuses, nothing is deleted
            if ($copy !== null) {
                $this->store->release($copy);
            }
        });
    }

    public function attachCopy(string $id, string $localFile): void
    {
        // Read without a lock, only to spare storing a file that would be refused: the transaction
        // below reads it again, locked, and decides
        $this->assertTakesACopy($this->found($id));
        $stored = $this->store->store($localFile, RuleCopyRules::FOLDER, RuleCopyRules::acceptedKinds(), RuleCopyRules::MAX_BYTES);

        try {
            DB::transaction(function () use ($id, $stored): void {
                $version = $this->locked($id);
                $this->assertTakesACopy($version);
                $previous = $version->copy_path;
                $version->forceFill(['copy_path' => $stored->path, 'copy_bytes' => $stored->bytes])->save();

                if ($previous !== null && $previous !== $stored->path) {
                    $this->store->release($previous);
                }
            });
        } catch (Throwable $exception) {
            $this->releaseOrphan($stored->path);

            throw $exception;
        }
    }

    public function removeCopy(string $id): void
    {
        DB::transaction(function () use ($id): void {
            $version = $this->locked($id);
            $copy = $version->copy_path;

            if ($copy === null) {
                return;
            }

            $version->forceFill(['copy_path' => null, 'copy_bytes' => null])->save();
            $this->store->release($copy);
        });
    }

    /**
     * Drafts, versions in force and repealed ones may keep the certified copy; a proposal is not
     * approved yet.
     */
    private function assertTakesACopy(RuleVersionModel $version): void
    {
        if ($version->status === RuleVersionStatus::Proposed) {
            throw new RuleVersionRefusedException(RuleVersionRefusal::CopyNotForProposals);
        }
    }

    /**
     * A file stored for a save that did not happen: let go of it so the library does not keep it
     * for ever. Never hides the save's own failure.
     */
    private function releaseOrphan(string $path): void
    {
        try {
            $this->store->release($path);
        } catch (Throwable $exception) {
            Log::warning('Transparency rules copy left unused after a failed save', [
                'path' => $path,
                'exception' => $exception::class,
            ]);
        }
    }

    /**
     * @return string the approval day, `Y-m-d`
     */
    private function setApproval(RuleVersionModel $version, ?DateTimeImmutable $approvedOn, ?DateTimeImmutable $registeredOn): string
    {
        if (! $approvedOn instanceof DateTimeImmutable) {
            throw new RuleVersionRefusedException(RuleVersionRefusal::ApprovalDateMissing);
        }

        $approved = $this->day($approvedOn);
        $today = $this->day($this->timezone->today());

        if ($approved > $today) {
            throw new RuleVersionRefusedException(RuleVersionRefusal::ApprovalInTheFuture);
        }

        $registered = null;
        if ($registeredOn instanceof DateTimeImmutable) {
            $registered = $this->day($registeredOn);

            if (! $version->kind->isRegistered()) {
                throw new RuleVersionRefusedException(RuleVersionRefusal::RegistrationNotApplicable);
            }
            if ($registered < $approved) {
                throw new RuleVersionRefusedException(RuleVersionRefusal::RegistrationBeforeApproval);
            }
            if ($registered > $today) {
                throw new RuleVersionRefusedException(RuleVersionRefusal::RegistrationInTheFuture);
            }
        }

        $version->forceFill(['approved_on' => $approved, 'registered_on' => $registered]);

        return $approved;
    }

    private function setRepealed(RuleVersionModel $version, ?DateTimeImmutable $approvedOn, ?DateTimeImmutable $repealedOn, ?DateTimeImmutable $registeredOn): void
    {
        $approved = $this->setApproval($version, $approvedOn, $registeredOn);

        if (! $repealedOn instanceof DateTimeImmutable) {
            throw new RuleVersionRefusedException(RuleVersionRefusal::RepealDateMissing);
        }

        $repealed = $this->day($repealedOn);

        if ($repealed < $approved) {
            throw new RuleVersionRefusedException(RuleVersionRefusal::RepealBeforeApproval);
        }
        if ($repealed > $this->day($this->timezone->today())) {
            throw new RuleVersionRefusedException(RuleVersionRefusal::RepealInTheFuture);
        }

        $version->forceFill(['repealed_on' => $repealed]);
    }

    /**
     * A repealed version was approved and repealed by the time the one in force was approved.
     *
     * @param  list<RuleVersionModel>  $siblings
     */
    private function assertBeforeTheVersionInForce(RuleVersionModel $version, array $siblings): void
    {
        $inForce = array_find($siblings, static fn (RuleVersionModel $other): bool => $other->status === RuleVersionStatus::InForce)?->approved_on?->format('Y-m-d');

        if ($inForce === null) {
            return;
        }
        if ((string) $version->approved_on?->format('Y-m-d') > $inForce) {
            throw new RuleVersionRefusedException(RuleVersionRefusal::ApprovalAfterTheVersionInForce);
        }
        if ((string) $version->repealed_on?->format('Y-m-d') > $inForce) {
            throw new RuleVersionRefusedException(RuleVersionRefusal::RepealAfterTheVersionInForce);
        }
    }

    /**
     * The version in force was not approved before any repealed one.
     *
     * @param  list<RuleVersionModel>  $siblings
     */
    private function assertNotBeforeARepealedVersion(string $approved, array $siblings): void
    {
        foreach ($siblings as $other) {
            if ($other->status === RuleVersionStatus::Repealed && (string) $other->approved_on?->format('Y-m-d') > $approved) {
                throw new RuleVersionRefusedException(RuleVersionRefusal::ApprovalBeforeARepealedVersion);
            }
        }
    }

    private function assertNameFree(RuleKind $kind, string $name, ?string $exceptId): void
    {
        $taken = RuleVersionModel::query()
            ->where('kind', $kind->value)
            ->where('name', $name)
            ->when($exceptId !== null, static fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($taken) {
            throw new RuleVersionRefusedException(RuleVersionRefusal::NameTaken);
        }
    }

    /**
     * Two saves racing for one name: the table's unique index refuses the second.
     *
     * @template T
     *
     * @param  Closure(): T  $write
     * @return T
     */
    private function unlessNameTaken(Closure $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException) {
            throw new RuleVersionRefusedException(RuleVersionRefusal::NameTaken);
        }
    }

    private function assertStatus(RuleVersionModel $version, RuleVersionStatus ...$allowed): void
    {
        if (! in_array($version->status, $allowed, true)) {
            throw new RuleVersionRefusedException(RuleVersionRefusal::WrongStatus);
        }
    }

    private function found(string $id): RuleVersionModel
    {
        if (! Str::isUuid($id)) {
            throw new RuleVersionNotFoundException;
        }

        return RuleVersionModel::query()->find($id) ?? throw new RuleVersionNotFoundException;
    }

    private function locked(string $id): RuleVersionModel
    {
        if (! Str::isUuid($id)) {
            throw new RuleVersionNotFoundException;
        }

        return RuleVersionModel::query()->whereKey($id)->lockForUpdate()->first() ?? throw new RuleVersionNotFoundException;
    }

    /**
     * The version and every other one of its kind, all locked at once and always in the same order
     * (by id), so two people changing versions of one kind wait for each other instead of
     * deadlocking. The kind never changes, so it is read without a lock first.
     *
     * @return array{0: RuleVersionModel, 1: list<RuleVersionModel>}
     */
    private function lockedWithItsKind(string $id): array
    {
        if (! Str::isUuid($id)) {
            throw new RuleVersionNotFoundException;
        }

        $kind = RuleVersionModel::query()->whereKey($id)->value('kind');
        if (! $kind instanceof RuleKind && ! is_string($kind)) {
            throw new RuleVersionNotFoundException;
        }

        $all = RuleVersionModel::query()->where('kind', $kind instanceof RuleKind ? $kind->value : $kind)->orderBy('id')->lockForUpdate()->get();

        $version = $all->firstWhere('id', $id) ?? throw new RuleVersionNotFoundException;

        return [$version, array_values($all->reject(static fn (RuleVersionModel $other): bool => $other->id === $id)->all())];
    }

    /**
     * Calendar days are kept and compared as `Y-m-d`.
     */
    private function day(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d');
    }

    private function name(string $name): string
    {
        $name = OneLineText::clean($name, self::NAME_MAX_LENGTH);

        return $name !== '' ? $name : throw new RuleVersionRefusedException(RuleVersionRefusal::NameMissing);
    }

    private function writeArticles(string $versionId, ParsedRuleText $parsed): void
    {
        $now = now();
        $rows = [];

        foreach ($parsed->articles as $position => $article) {
            $rows[] = [
                'id' => (string) Str::uuid7(),
                'version_id' => $versionId,
                'position' => $position,
                'headings' => json_encode($article->headings, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'label' => $article->label,
                'number' => $article->number,
                'title' => $article->title,
                'body' => $article->body,
                'anchor' => $article->anchor,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            RuleArticleModel::query()->insert($chunk);
        }
    }
}
