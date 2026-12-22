<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Application\Mail\Services\MailSubjectMuteServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Transparency\Application\Services\PublicationNoticesInterface;
use Modules\Transparency\Domain\Notices\NoticeWait;
use Modules\Transparency\Domain\Notices\Publication;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendPublicationNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Models\AnnouncementModel;
use Modules\Transparency\Infrastructure\Notices\Models\NoticeWaitModel;
use Modules\Transparency\Notifications\PublicationsNotification;

final readonly class PublicationNotices implements PublicationNoticesInterface
{
    public function __construct(
        private ImpersonationContextInterface $impersonation,
        private MailSubjectMuteServiceInterface $subjects,
        private NoticeQueue $queue,
    ) {}

    public function published(Publication $publication, bool $silently = false): void
    {
        // The safety net undoes the save anyway; nothing of it may reach the queue
        if ($this->impersonation->isActive()) {
            return;
        }

        DB::transaction(function () use ($publication, $silently): void {
            // The same row first, always: two publications at once wait for each other, and for the
            // job that is sending
            $wait = NoticeWaitModel::locked(NoticeWaitModel::PUBLICATIONS);
            $announcement = $this->announcementOf($publication);

            if ($announcement->announced_at !== null) {
                return;
            }

            if ($silently) {
                $announcement->update(['announced_at' => now()]);
                Log::info('Transparency publication not announced to the members', [
                    'actor_id' => Auth::id(),
                    'subject_type' => $publication->thing->value,
                    'subject_id' => $publication->id,
                ]);

                return;
            }

            $next = NoticeWait::from(now()->startOfSecond()->toDateTimeImmutable(), $wait->started_at?->toDateTimeImmutable());
            $waitId = (string) Str::uuid7();
            $wait->update(['wait_id' => $waitId, 'started_at' => Carbon::instance($next->startedAt), 'due_at' => Carbon::instance($next->dueAt)]);
            $this->queue->afterCommit(new SendPublicationNoticeJob($waitId), $next->dueAt);
        });
    }

    public function takenDown(Publication $publication): void
    {
        $this->forgetNoticeOf($this->find($publication));
    }

    public function forget(Publication ...$publications): void
    {
        foreach ($publications as $publication) {
            $announcement = $this->find($publication);
            $announcement?->delete();
            $this->forgetNoticeOf($announcement);
        }
    }

    /**
     * The whole notice, whatever else it named: its text cannot be written again
     */
    private function forgetNoticeOf(?AnnouncementModel $announcement): void
    {
        if ($announcement?->notice_id !== null) {
            $this->subjects->forgetSubject(PublicationsNotification::SUBJECT, $announcement->notice_id);
        }
    }

    private function find(Publication $publication): ?AnnouncementModel
    {
        return AnnouncementModel::query()
            ->where('subject_type', $publication->thing->value)
            ->where('subject_id', $publication->id)
            ->first();
    }

    private function announcementOf(Publication $publication): AnnouncementModel
    {
        $key = ['subject_type' => $publication->thing->value, 'subject_id' => $publication->id];
        AnnouncementModel::query()->insertOrIgnore(['id' => (string) Str::uuid7(), ...$key]);

        return AnnouncementModel::query()->where($key)->firstOrFail();
    }
}
