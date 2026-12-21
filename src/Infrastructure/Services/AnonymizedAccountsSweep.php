<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\Mail\Services\MailSubjectMuteServiceInterface;
use App\Application\SiteNotifications\Services\SiteNotificationServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Builder;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\TransparencyServiceProvider;

/**
 * What an anonymized account leaves in the module: the link to the board's entries (the written
 * name and the position stay, they belong to the association) and its requests for documentation,
 * with the notices and mutes about each one; the requests it answered lose their closer.
 *
 * One logic for the listeners (one account, right when it is anonymized) and for the sweep (every
 * anonymized account, for those anonymized while the module was off, when nobody was listening).
 * Idempotent: a second run finds nothing left. Accounts only deactivated are never touched.
 */
final readonly class AnonymizedAccountsSweep
{
    private const int CHUNK = 100;

    public function __construct(
        private SiteNotificationServiceInterface $notices,
        private MailSubjectMuteServiceInterface $mutes,
    ) {}

    public function forAccount(string $userId): void
    {
        $this->release(static fn (Builder $query): Builder => $query->where('user_id', $userId), $userId);
    }

    public function forAllAnonymized(): void
    {
        $this->release(
            static fn (Builder $query): Builder => $query->whereIn('user_id', self::anonymizedIds()),
            null,
        );
    }

    /**
     * @param  \Closure(Builder<*>): Builder<*>  $ofAccounts  narrows a query on a `user_id` column
     */
    private function release(\Closure $ofAccounts, ?string $closedBy): void
    {
        $ofAccounts(BoardMemberModel::query())->update(['user_id' => null]);

        // Deleted in chunks, so the sweep stays cheap on a site with many requests
        do {
            $ids = $ofAccounts(DocumentRequestModel::query())->limit(self::CHUNK)->pluck('id');

            DocumentRequestModel::query()->whereIn('id', $ids)->delete();

            foreach ($ids as $id) {
                $this->notices->forgetSubject(TransparencyServiceProvider::SUBJECT_REQUEST, (string) $id);
                $this->mutes->forgetSubject(TransparencyServiceProvider::SUBJECT_REQUEST, (string) $id);
            }
        } while ($ids->count() === self::CHUNK);

        $closers = $closedBy === null
            ? DocumentRequestModel::query()->whereIn('closed_by', self::anonymizedIds())
            : DocumentRequestModel::query()->where('closed_by', $closedBy);
        $closers->update(['closed_by' => null]);
    }

    /**
     * Accounts that were anonymized, deactivated or not (anonymizing soft-deletes them too).
     *
     * @return Builder<UserModel>
     */
    private static function anonymizedIds(): Builder
    {
        return UserModel::query()->withTrashed()->whereNotNull('anonymized_at')->select('id');
    }
}
