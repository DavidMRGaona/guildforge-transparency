<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices;

use DateTimeInterface;
use Modules\Transparency\Domain\Enums\AssemblyNoticeKind;
use Modules\Transparency\Domain\Notices\AssemblyPlan;
use Modules\Transparency\Infrastructure\Notices\Models\AssemblyNoticeModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;

/**
 * What there is to tell about an assembly now: the difference between what members last heard and
 * how it is, or its cancellation when it was deleted.
 */
final readonly class AssemblyNews
{
    private function __construct(
        public AssemblyNoticeKind $kind,
        /** The assembly now, or the one members knew when it is cancelled */
        public AssemblyPlan $plan,
        public ?AssemblyPlan $before,
    ) {}

    /**
     * The assembly as it is now; a deleted one is the last members heard of, cancelled. Null when it
     * is gone and they never heard of it.
     */
    public static function planOf(?AssemblyModel $assembly, AssemblyNoticeModel $notice): ?AssemblyPlan
    {
        return $assembly instanceof AssemblyModel ? $assembly->plan() : $notice->announced()?->cancelled();
    }

    /**
     * Null when there is nothing to tell, or the assembly it is about is past.
     */
    public static function between(AssemblyNoticeModel $notice, ?AssemblyPlan $now): ?self
    {
        $before = $notice->announced();
        $kind = $now?->noticeSince($before);

        if (! $now instanceof AssemblyPlan || ! $kind instanceof AssemblyNoticeKind) {
            return null;
        }

        $plan = $kind === AssemblyNoticeKind::Cancelled && $before instanceof AssemblyPlan ? $before->cancelled() : $now;

        return $plan->isPast(now()->toDateTimeImmutable()) ? null : new self($kind, $plan, $kind === AssemblyNoticeKind::Changed ? $before : null);
    }

    /**
     * Whether it cannot wait until then: the assembly starts first, or the one members still expect
     * does (one already past, nobody expects any more).
     */
    public function isUrgentBy(DateTimeInterface $instant): bool
    {
        return $this->plan->heldAt <= $instant
            || ($this->before instanceof AssemblyPlan && $this->before->heldAt <= $instant && ! $this->before->isPast(now()->toDateTimeImmutable()));
    }
}
