<?php

declare(strict_types=1);

namespace Modules\Transparency\Listeners;

use App\Application\Mail\Services\MailSubjectMuteServiceInterface;
use App\Application\SiteNotifications\Services\SiteNotificationServiceInterface;
use App\Domain\Events\UserAnonymized;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\TransparencyServiceProvider;

/**
 * An anonymized account keeps no requests for documentation, and the answers it gave as a manager
 * lose their author (the board's written answer stays with the member it was for). Not queued: the
 * deletion happens when the account is anonymized, with the notices and mutes about each request.
 */
final readonly class ForgetAnonymizedAccountRequests
{
    public function __construct(
        private SiteNotificationServiceInterface $notices,
        private MailSubjectMuteServiceInterface $mutes,
    ) {}

    public function handle(UserAnonymized $event): void
    {
        $ids = DocumentRequestModel::query()->where('user_id', $event->userId)->pluck('id');

        DocumentRequestModel::query()->where('user_id', $event->userId)->delete();
        DocumentRequestModel::query()->where('closed_by', $event->userId)->update(['closed_by' => null]);

        foreach ($ids as $id) {
            $this->notices->forgetSubject(TransparencyServiceProvider::SUBJECT_REQUEST, (string) $id);
            $this->mutes->forgetSubject(TransparencyServiceProvider::SUBJECT_REQUEST, (string) $id);
        }
    }
}
