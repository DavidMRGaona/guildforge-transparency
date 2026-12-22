<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Domain\Privacy\Exceptions\RetentionPolicyUnavailableException;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\Infrastructure\PersonalData\AgendaProposalsPersonalDataSource;
use Modules\Transparency\Infrastructure\PersonalData\BoardNames;
use Modules\Transparency\Infrastructure\PersonalData\BoardPositionsPersonalDataSource;
use Modules\Transparency\Infrastructure\PersonalData\DocumentRequestsPersonalDataSource;
use Throwable;

/**
 * What the personal data sources of the module could not do when an account was erased. The core
 * runs them inside every anonymization, so only two things are left: accounts anonymized while the
 * module was off, erased here by the same sources, and names of the board whose period ends later.
 * Idempotent: a second run finds nothing left. Accounts only deactivated are never touched.
 */
final readonly class AnonymizedAccountsSweep
{
    public function __construct(
        private RetentionPolicyInterface $retention,
        private DocumentRequestsPersonalDataSource $requests,
        private AgendaProposalsPersonalDataSource $proposals,
        private BoardPositionsPersonalDataSource $positions,
        private BoardNames $names,
    ) {}

    /**
     * @return bool whether every account could be erased; one that could not is logged and tried in the next run
     *
     * @throws RetentionPolicyUnavailableException nothing is erased in this run
     */
    public function run(): bool
    {
        // Asked before anything is erased: without it, this run erases nothing at all
        $this->retention->formerMembers();

        $complete = true;

        foreach ($this->missedAccounts() as $userId) {
            $complete = $this->erase($userId) && $complete;
        }

        $this->names->eraseExpired();

        return $complete;
    }

    /**
     * An account deleted for good takes its links with it, and nothing is left for a later run to
     * find: the names of the board are marked now, and a failure there stops the deletion.
     */
    public function beforeDeletingForGood(string $userId): void
    {
        $this->names->release($userId);

        foreach ([$this->requests, $this->proposals] as $source) {
            $this->forgetNoticesOf($source, $userId);
        }
    }

    private function forgetNoticesOf(PersonalDataSourceInterface $source, string $userId): void
    {
        try {
            // In its own savepoint: a failed query must not break the deletion's transaction
            DB::transaction(static fn () => $source->eraseFor(PersonalDataSubject::forAccount($userId)));
        } catch (Throwable $exception) {
            // The rows go with the account all the same; only their notices and mutes may stay
            Log::warning('Transparency: the notices about what a deleted account had sent could not be removed', [
                'user_id' => $userId,
                'source' => $source->key(),
                'exception' => $exception::class,
            ]);
        }
    }

    private function erase(string $userId): bool
    {
        $account = PersonalDataSubject::forAccount($userId);

        try {
            DB::transaction(function () use ($account): void {
                $this->requests->eraseFor($account);
                $this->proposals->eraseFor($account);
                $this->positions->eraseFor($account);
            });

            return true;
        } catch (Throwable $exception) {
            Log::warning('Transparency: an anonymized account could not be erased, the next sweep will retry', [
                'user_id' => $userId,
                'exception' => $exception::class,
            ]);

            return false;
        }
    }

    /**
     * Anonymized accounts that still have something here, deactivated or not: one deactivated
     * earlier can be anonymized afterwards, and it is still soft-deleted.
     *
     * @return list<string>
     */
    private function missedAccounts(): array
    {
        return array_values(UserModel::query()
            ->withTrashed()
            ->whereNotNull('anonymized_at')
            ->where(static function (Builder $left): void {
                $left->whereIn('id', BoardMemberModel::query()->whereNotNull('user_id')->select('user_id'))
                    ->orWhereIn('id', DocumentRequestModel::query()->select('user_id'))
                    ->orWhereIn('id', DocumentRequestModel::query()->whereNotNull('closed_by')->select('closed_by'))
                    ->orWhereIn('id', AgendaProposalModel::query()->select('user_id'))
                    ->orWhereIn('id', AgendaProposalModel::query()->whereNotNull('closed_by')->select('closed_by'));
            })
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all());
    }
}
