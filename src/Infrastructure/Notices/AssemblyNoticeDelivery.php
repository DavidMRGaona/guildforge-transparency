<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices;

use Illuminate\Support\Facades\DB;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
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
    ) {}

    public function deliver(string $assemblyId, string $dueAt): void
    {
        DB::transaction(function () use ($assemblyId, $dueAt): void {
            $notice = AssemblyNoticeModel::query()->lockForUpdate()->find($assemblyId);

            // Sent already, or a later edit started the wait again with a job of its own
            if ($notice?->due_at === null || ! $notice->due_at->equalTo($dueAt)) {
                return;
            }

            $assembly = AssemblyModel::query()->find($assemblyId);
            $now = AssemblyNews::planOf($assembly, $notice);
            $news = AssemblyNews::between($notice, $now);
            $notice->due_at = null;

            // With the block hidden nobody is told, and what members last heard stays as it was
            if ($now instanceof AssemblyPlan && $news instanceof AssemblyNews && $this->settings->shows(PortalBlock::Assembly)) {
                $this->members->start(static fn (): AssemblyNotification => new AssemblyNotification($assemblyId, $news->kind, $news->plan, $news->before));
                $notice->announce($now, $news->kind);
            }

            $assembly instanceof AssemblyModel ? $notice->save() : $notice->delete();
        });
    }
}
