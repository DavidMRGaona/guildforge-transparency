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
use Modules\Transparency\Domain\Notices\NoticeLimits;
use Modules\Transparency\Domain\Notices\NoticeWait;
use Modules\Transparency\Domain\Notices\Publication;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendPublicationNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Models\AnnouncementModel;
use Modules\Transparency\Infrastructure\Notices\Models\NoticeDeliveryModel;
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

            $this->startWait($wait);
        });
    }

    public function takenDown(Publication $publication): void
    {
        $this->takeBack([$publication], forget: false);
    }

    public function forget(Publication ...$publications): void
    {
        $this->takeBack(array_values($publications), forget: true);
    }

    /**
     * The notices that named them go whole, since their text cannot be written again. Whoever had
     * not read a recent one would never hear of the rest of it, so what it named counts as not told:
     * what is left is told in a new notice, and what was taken down when it is published again. An
     * old one is only taken away: nothing of it is news any more.
     *
     * @param  list<Publication>  $publications
     */
    private function takeBack(array $publications, bool $forget): void
    {
        if ($this->impersonation->isActive()) {
            return;
        }

        DB::transaction(function () use ($publications, $forget): void {
            // Before reading which notice each one went in: the job that is sending decides it
            $wait = NoticeWaitModel::locked(NoticeWaitModel::PUBLICATIONS);
            $gone = array_values(array_filter(array_map($this->find(...), $publications)));

            if ($forget) {
                AnnouncementModel::query()->whereKey(array_column($gone, 'id'))->delete();
            }

            $toTell = false;

            foreach ($gone as $announcement) {
                if ($announcement->notice_id === null) {
                    continue;
                }

                $this->subjects->forgetSubject(PublicationsNotification::SUBJECT, $announcement->notice_id);

                if ($announcement->announced_at?->isAfter(now()->subHours(NoticeLimits::GIVE_UP_HOURS)) === true) {
                    $toTell = $this->takeAsNotTold($announcement) || $toTell;
                }
            }

            if ($toTell) {
                $this->startWait($wait);
            }
        });
    }

    /**
     * @return bool whether the notice named something else, which is now waiting
     */
    private function takeAsNotTold(AnnouncementModel $announcement): bool
    {
        // On its way still: whoever it had not got to hears of it in the new one
        NoticeDeliveryModel::query()->whereKey($announcement->notice_id)->delete();
        AnnouncementModel::query()->whereKey($announcement->id)->delete();

        return AnnouncementModel::query()
            ->where('notice_id', $announcement->notice_id)
            ->update(['notice_id' => null, 'announced_at' => null]) > 0;
    }

    private function startWait(NoticeWaitModel $wait): void
    {
        $next = NoticeWait::from(now()->startOfSecond()->toDateTimeImmutable(), $wait->started_at?->toDateTimeImmutable());
        $waitId = (string) Str::uuid7();
        $wait->update(['wait_id' => $waitId, 'started_at' => Carbon::instance($next->startedAt), 'due_at' => Carbon::instance($next->dueAt)]);
        $this->queue->afterCommit(new SendPublicationNoticeJob($waitId), $next->dueAt);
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
