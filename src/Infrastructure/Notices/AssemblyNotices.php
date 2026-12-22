<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Application\Mail\Services\MailSubjectMuteServiceInterface;
use App\Application\SiteNotifications\Services\SiteNotificationServiceInterface;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Transparency\Application\Services\AssemblyNoticesInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Notices\AssemblyPlan;
use Modules\Transparency\Domain\Notices\NoticeWait;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendAssemblyNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Models\AssemblyNoticeModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Notifications\AssemblyNotification;

/**
 * Bound scoped: whether the save running is a silent one is kept here, never beyond the request.
 */
final class AssemblyNotices implements AssemblyNoticesInterface
{
    /** How many silently() calls are running, one inside another */
    private int $silent = 0;

    public function __construct(
        private readonly ImpersonationContextInterface $impersonation,
        private readonly PortalSettingsInterface $settings,
        private readonly SiteNotificationServiceInterface $bell,
        private readonly MailSubjectMuteServiceInterface $subjects,
        private readonly NoticeQueue $queue,
    ) {}

    public function silently(Closure $save): mixed
    {
        $this->silent++;

        try {
            return $save();
        } finally {
            $this->silent--;
        }
    }

    public function changed(string $assemblyId, ?AssemblyPlan $before): void
    {
        // The safety net undoes the save anyway; nothing of it may reach the queue
        if ($this->impersonation->isActive()) {
            return;
        }

        DB::transaction(function () use ($assemblyId, $before): void {
            // Its row first, always: two edits at once wait for each other, and for the job sending
            AssemblyNoticeModel::query()->insertOrIgnore(['assembly_id' => $assemblyId]);
            $notice = AssemblyNoticeModel::query()->lockForUpdate()->findOrFail($assemblyId);

            $assembly = AssemblyModel::query()->find($assemblyId);

            if ($this->wasReadWithoutNotice($notice, $before, $assembly?->plan())) {
                $notice->announce($before);
                $notice->save();
            }

            if ($assembly?->status !== AssemblyStatus::Called) {
                $this->readBeforeItWasCalledOff($notice, $before);
            }

            $now = AssemblyNews::planOf($assembly, $notice);
            $news = null;

            if ($before?->status === AssemblyStatus::Held && $now?->status === AssemblyStatus::Cancelled) {
                // It took place: cancelling or deleting it afterwards calls nothing off
                $notice->announce($now);
                $notice->save();
            } elseif ($this->silent > 0) {
                $this->takeAsTold($notice, $now);
            } else {
                $news = AssemblyNews::between($notice, $now);
            }

            if ($news instanceof AssemblyNews) {
                $this->wait($notice, $news);
            }

            if (! $assembly instanceof AssemblyModel) {
                $this->forgetDeleted($notice, $news instanceof AssemblyNews);
            }
        });
    }

    /**
     * Members read it in the portal although no notice told them: it was called before there were
     * notices, or while its block was hidden. One already past counts only when it now gets another
     * second call: with a new date, it was written with a wrong one.
     *
     * @phpstan-assert-if-true AssemblyPlan $before
     */
    private function wasReadWithoutNotice(AssemblyNoticeModel $notice, ?AssemblyPlan $before, ?AssemblyPlan $now): bool
    {
        return $before?->status === AssemblyStatus::Called
            && $notice->announced_status === null
            && $notice->wait_id === null
            && (! $before->isPast(now()->toDateTimeImmutable()) || $now?->hasAnotherSecondCallThan($before) === true)
            && $this->settings->shows(PortalBlock::Assembly);
    }

    /**
     * Called off with a change still waiting: the portal already showed members a later last call than
     * the one they were told, so that is the assembly they may still go to, and the one called off.
     */
    private function readBeforeItWasCalledOff(AssemblyNoticeModel $notice, ?AssemblyPlan $before): void
    {
        $known = $notice->announced();

        if ($known?->status === AssemblyStatus::Called
            && $before?->status === AssemblyStatus::Called
            && $before->replacesWhenCalledOff($known, now()->toDateTimeImmutable())
            && $this->settings->shows(PortalBlock::Assembly)) {
            $notice->announce($before);
            $notice->save();
        }
    }

    /**
     * Every edit starts the wait again. What cannot wait goes out at once: an assembly that starts
     * before the wait would end, or that members expect by then.
     */
    private function wait(AssemblyNoticeModel $notice, AssemblyNews $news): void
    {
        $end = $this->endOfWait();
        $dueAt = $news->isUrgentBy($end) ? now()->startOfSecond() : $end;
        $waitId = (string) Str::uuid7();
        $notice->update(['wait_id' => $waitId, 'due_at' => $dueAt]);
        $this->queue->afterCommit(new SendAssemblyNoticeJob($notice->assembly_id, $waitId), $dueAt);
    }

    private function endOfWait(): Carbon
    {
        return now()->startOfSecond()->addMinutes(NoticeWait::MINUTES);
    }

    private function takeAsTold(AssemblyNoticeModel $notice, ?AssemblyPlan $now): void
    {
        Log::info('Transparency assembly saved without telling the members', [
            'actor_id' => Auth::id(),
            'assembly_id' => $notice->assembly_id,
        ]);

        // A call or a change already waiting is still told, with this edit in it
        $waits = $notice->wait_id !== null && $now?->status === AssemblyStatus::Called;

        if ($waits) {
            $news = AssemblyNews::between($notice, $now);

            // At its own time, unless the edit leaves no time for it: then at once, as any other
            if ($news?->isUrgentBy($this->endOfWait()) === true) {
                $this->wait($notice, $news);
            }

            return;
        }

        if ($now instanceof AssemblyPlan && $now->status !== AssemblyStatus::Held) {
            $notice->announce($now);
            $notice->save();
        }
    }

    /**
     * Its notices in the bell name something that is gone, except the one that says it is cancelled:
     * whoever has not read it yet still needs it. Who muted the assembly is remembered as long as a
     * cancellation may still reach them (NoticeRecovery forgets them on its date).
     */
    private function forgetDeleted(AssemblyNoticeModel $notice, bool $willBeTold): void
    {
        if ($willBeTold) {
            $this->bell->forgetSubject(AssemblyNotification::SUBJECT, $notice->assembly_id);

            return;
        }

        if ($this->silent === 0 && $notice->cancellation_told && $notice->announced()?->isPast(now()->toDateTimeImmutable()) === false) {
            return;
        }

        $this->subjects->forgetSubject(AssemblyNotification::SUBJECT, $notice->assembly_id);
        $notice->delete();
    }
}
