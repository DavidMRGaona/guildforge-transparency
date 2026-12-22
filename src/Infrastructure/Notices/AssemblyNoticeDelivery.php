<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices;

use App\Application\Mail\Services\MailSubjectMuteServiceInterface;
use Illuminate\Support\Facades\DB;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\AssemblyNoticeKind;
use Modules\Transparency\Domain\Enums\MemberNoticeKind;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Notices\AssemblyPlan;
use Modules\Transparency\Infrastructure\Notices\Models\AssemblyNoticeModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Notifications\AssemblyNotification;

/**
 * Sends the notice about an assembly whose wait is over: what changed since members last heard of
 * it, if anything did in the end.
 */
final readonly class AssemblyNoticeDelivery
{
    public function __construct(
        private PortalSettingsInterface $settings,
        private MemberNoticeDelivery $members,
        private MailSubjectMuteServiceInterface $subjects,
    ) {}

    public function deliver(string $assemblyId, string $waitId): void
    {
        DB::transaction(function () use ($assemblyId, $waitId): void {
            $notice = AssemblyNoticeModel::query()->lockForUpdate()->find($assemblyId);

            // Sent already, or a later edit started the wait again with a job of its own
            if (! $notice instanceof AssemblyNoticeModel || $notice->wait_id !== $waitId) {
                return;
            }

            $assembly = AssemblyModel::query()->find($assemblyId);
            $now = AssemblyNews::planOf($assembly, $notice);
            $news = AssemblyNews::between($notice, $now);

            // With the block hidden nobody is told, and what members last heard stays as it was
            if ($now instanceof AssemblyPlan && $news instanceof AssemblyNews && $this->settings->shows(PortalBlock::Assembly)) {
                $this->members->start(MemberNoticeKind::Assembly, $this->notificationOf($assemblyId, $news)->content());
                $notice->announce($now, $news->kind);
                $notice->save();

                return;
            }

            if ($assembly instanceof AssemblyModel) {
                $notice->update(['wait_id' => null, 'due_at' => null]);

                return;
            }

            $this->subjects->forgetSubject(AssemblyNotification::SUBJECT, $assemblyId);
            $notice->delete();
        });
    }

    private function notificationOf(string $assemblyId, AssemblyNews $news): AssemblyNotification
    {
        return new AssemblyNotification(
            $assemblyId,
            $news->kind,
            $news->kind === AssemblyNoticeKind::Cancelled ? $news->plan->told() : $news->before?->told(),
            $news->before instanceof AssemblyPlan && $news->before->onlineUrl !== $news->plan->onlineUrl,
        );
    }
}
