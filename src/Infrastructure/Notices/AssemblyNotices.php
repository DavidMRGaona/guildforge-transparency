<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Application\Mail\Services\MailSubjectMuteServiceInterface;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Transparency\Application\Services\AssemblyNoticesInterface;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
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

    public function changed(string $assemblyId): void
    {
        // The safety net undoes the save anyway; nothing of it may reach the queue
        if ($this->impersonation->isActive()) {
            return;
        }

        DB::transaction(function () use ($assemblyId): void {
            // Its row first, always: two edits at once wait for each other, and for the job sending
            AssemblyNoticeModel::query()->insertOrIgnore(['assembly_id' => $assemblyId]);
            $notice = AssemblyNoticeModel::query()->lockForUpdate()->findOrFail($assemblyId);
            $assembly = AssemblyModel::query()->find($assemblyId);
            $now = AssemblyNews::planOf($assembly, $notice);

            if ($this->silent > 0) {
                $this->takeAsTold($notice, $now);
            } elseif (AssemblyNews::between($notice, $now) instanceof AssemblyNews) {
                $dueAt = now()->startOfSecond()->addMinutes(NoticeWait::MINUTES);
                $notice->update(['due_at' => $dueAt]);
                $this->queue->afterCommit(new SendAssemblyNoticeJob($assemblyId, $dueAt->toAtomString()), $dueAt);
            }

            if (! $assembly instanceof AssemblyModel) {
                // Its notices name something that is gone, except the one that says it is cancelled:
                // whoever has not read it yet still needs it
                if (! $notice->cancellation_told) {
                    $this->subjects->forgetSubject(AssemblyNotification::SUBJECT, $assemblyId);
                }

                if ($this->silent > 0 || $notice->due_at === null || $notice->announced_status !== AssemblyStatus::Called) {
                    $notice->delete();
                }
            }
        });
    }

    private function takeAsTold(AssemblyNoticeModel $notice, ?AssemblyPlan $now): void
    {
        Log::info('Transparency assembly saved without telling the members', [
            'actor_id' => Auth::id(),
            'assembly_id' => $notice->assembly_id,
        ]);

        // A call or a change already waiting is still told, with this edit in it
        $waits = $notice->due_at !== null && $now?->status === AssemblyStatus::Called;

        if ($now instanceof AssemblyPlan && ! $waits && $now->status !== AssemblyStatus::Held) {
            $notice->announce($now);
            $notice->save();
        }
    }
}
