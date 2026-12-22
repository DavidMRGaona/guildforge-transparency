<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices;

use App\Application\Mail\Services\MailSubjectMuteServiceInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Transparency\Domain\Notices\NoticeLimits;
use Modules\Transparency\Infrastructure\Notices\Jobs\DeliverMemberNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Models\AnnouncementModel;
use Modules\Transparency\Infrastructure\Notices\Models\AssemblyNoticeModel;
use Modules\Transparency\Infrastructure\Notices\Models\NoticeDeliveryModel;
use Modules\Transparency\Infrastructure\Notices\Models\NoticeWaitModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Notifications\AssemblyNotification;
use Throwable;

/**
 * Takes up the notices whose job was lost or ran out of tries, every few minutes, and drops those
 * too old to be worth it. One whose job is still alive is not told twice: whoever comes second finds
 * the wait or the batch taken.
 */
final readonly class NoticeRecovery
{
    public function __construct(
        private PublicationNoticeDelivery $publications,
        private AssemblyNoticeDelivery $assemblies,
        private MailSubjectMuteServiceInterface $subjects,
    ) {}

    /**
     * @return bool whether everything could be looked at; what could not is logged and tried in the next run
     */
    public function run(): bool
    {
        $overdue = now()->subMinutes(NoticeLimits::OVERDUE_MINUTES);
        $steps = [$this->forgetPastAssemblies(...), $this->resumeDeliveries(...)];

        $wait = NoticeWaitModel::query()->whereNotNull('wait_id')->where('due_at', '<=', $overdue)->find(NoticeWaitModel::PUBLICATIONS);
        if ($wait instanceof NoticeWaitModel) {
            $steps[] = fn () => $this->resumePublications((string) $wait->wait_id, $wait->due_at?->isBefore($this->tooOld()) ?? false);
        }

        // Told however late, until the assembly starts: the delivery drops those already past
        foreach (AssemblyNoticeModel::query()->whereNotNull('wait_id')->where('due_at', '<=', $overdue)->get() as $notice) {
            $steps[] = fn () => $this->assemblies->deliver($notice->assembly_id, (string) $notice->wait_id);
        }

        $failed = array_filter($steps, fn (Closure $step): bool => ! $this->attempt($step));

        return $failed === [];
    }

    private function resumePublications(string $waitId, bool $tooOld): void
    {
        if (! $tooOld) {
            $this->publications->deliver($waitId);

            return;
        }

        DB::transaction(static function () use ($waitId): void {
            $wait = NoticeWaitModel::locked(NoticeWaitModel::PUBLICATIONS);

            if ($wait->wait_id !== $waitId) {
                return;
            }

            // Nobody was told: publishing them again would tell
            $dropped = AnnouncementModel::query()->whereNull('announced_at')->delete();
            $wait->finish();
            Log::warning('Transparency publications not told in time and given up', ['publications' => $dropped]);
        });
    }

    private function resumeDeliveries(): void
    {
        $abandoned = NoticeDeliveryModel::query()->where('created_at', '<=', $this->tooOld())->delete();

        if ($abandoned > 0) {
            Log::warning('Transparency notices not delivered in time and given up', ['notices' => $abandoned]);
        }

        $stalled = NoticeDeliveryModel::query()->where('updated_at', '<=', now()->subMinutes(NoticeLimits::STALLED_MINUTES))->get();

        foreach ($stalled as $delivery) {
            // Counted as moving from now on, so the next runs do not queue it once more
            $delivery->touch();
            DeliverMemberNoticeJob::dispatch($delivery->id);
        }
    }

    /**
     * A deleted assembly keeps its row until its last call starts: who muted it, and the notice of its
     * cancellation, still matter until then.
     */
    private function forgetPastAssemblies(): void
    {
        $gone = AssemblyNoticeModel::query()
            ->whereNull('wait_id')
            ->where('announced_held_at', '<=', now())
            // Until its last call starts, as every notice (ToldAssembly::isPast())
            ->where(static fn (Builder $second): Builder => $second->whereNull('announced_second_call_at')->orWhere('announced_second_call_at', '<=', now()))
            ->whereNotIn('assembly_id', AssemblyModel::query()->select('id'))
            ->get();

        foreach ($gone as $notice) {
            DB::transaction(function () use ($notice): void {
                $this->subjects->forgetSubject(AssemblyNotification::SUBJECT, $notice->assembly_id);
                $notice->delete();
            });
        }
    }

    private function tooOld(): Carbon
    {
        return now()->subHours(NoticeLimits::GIVE_UP_HOURS);
    }

    /**
     * @param  Closure(): void  $step
     */
    private function attempt(Closure $step): bool
    {
        try {
            $step();

            return true;
        } catch (Throwable $exception) {
            Log::warning('Transparency notice could not be taken up again', ['exception' => $exception::class]);

            return false;
        }
    }
}
