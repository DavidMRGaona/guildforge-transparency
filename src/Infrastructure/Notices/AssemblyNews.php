<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices;

use DateTimeImmutable;
use DateTimeInterface;
use Modules\Transparency\Domain\Enums\AssemblyNoticeKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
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
     * Null when there is nothing to tell, or it is too late: the last call has started (of a change,
     * the one members knew counts too; ToldAssembly::isPastSince()).
     */
    public static function between(AssemblyNoticeModel $notice, ?AssemblyPlan $now): ?self
    {
        $before = $notice->announced();
        $kind = $now?->noticeSince($before);

        if (! $now instanceof AssemblyPlan || ! $kind instanceof AssemblyNoticeKind) {
            return null;
        }

        $time = now()->toDateTimeImmutable();

        if ($kind === AssemblyNoticeKind::Changed && $before instanceof AssemblyPlan) {
            return $now->told()->isPastSince($before->told(), $time) ? null : new self($kind, $now, $before);
        }

        if ($kind === AssemblyNoticeKind::Cancelled && $before instanceof AssemblyPlan) {
            return self::callingOff($before, $now, $time);
        }

        return $now->isPast($time) ? null : new self($kind, $now, null);
    }

    /**
     * What there is to tell when an assembly is cancelled or deleted; null when nobody expects it any
     * more. One that was already marked as held, or whose cancellation told nobody, took place or was
     * over as far as they know, unless they are still to go to its first call.
     *
     * @param  AssemblyPlan  $row  as it was stored until then: cancelling keeps its dates
     */
    public static function ofCallingOff(AssemblyNoticeModel $notice, AssemblyPlan $row): ?self
    {
        $known = $notice->announced();
        $time = now()->toDateTimeImmutable();

        if ($known?->status !== AssemblyStatus::Called) {
            return null;
        }

        $isExpected = $row->status === AssemblyStatus::Called || ($row->status === AssemblyStatus::Cancelled && $notice->wait_id !== null);

        return $isExpected || $known->heldAt > $time ? self::callingOff($known, $row, $time) : null;
    }

    private static function callingOff(AssemblyPlan $known, AssemblyPlan $row, DateTimeImmutable $time): ?self
    {
        $plan = $row->replacesWhenCalledOff($known, $time) ? $row : $known;

        return $plan->isPast($time) ? null : new self(AssemblyNoticeKind::Cancelled, $plan->cancelled(), null);
    }

    /**
     * Whether it cannot wait until then: one of its calls starts first, or one of those members still
     * expect does (one already started, nobody expects any more).
     */
    public function isUrgentBy(DateTimeInterface $instant): bool
    {
        $time = now()->toDateTimeImmutable();

        return $this->plan->startsBetween($time, $instant) || $this->before?->startsBetween($time, $instant) === true;
    }
}
