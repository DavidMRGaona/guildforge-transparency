<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Notices;

use DateTimeImmutable;
use DateTimeInterface;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyNoticeKind;
use Modules\Transparency\Domain\Enums\AssemblyPlanField;
use Modules\Transparency\Domain\Enums\AssemblyStatus;

/**
 * An assembly as far as whoever attends is concerned: whether it is called, when and where. The
 * one members last heard of is kept, and what they are told is the difference with the one there
 * is now, however many edits there were between the two.
 */
final readonly class AssemblyPlan
{
    public function __construct(
        public AssemblyKind $kind,
        public DateTimeImmutable $heldAt,
        /** Its second call, always after the first; null when it has none */
        public ?DateTimeImmutable $secondCallAt,
        public ?string $place,
        public ?string $onlineUrl,
        public AssemblyStatus $status,
    ) {}

    /**
     * What members have to be told; null when nothing.
     *
     * @param  self|null  $announced  the plan they last heard of; null when they never heard of it
     */
    public function noticeSince(?self $announced): ?AssemblyNoticeKind
    {
        $wasCalled = $announced?->status === AssemblyStatus::Called;

        return match ($this->status) {
            AssemblyStatus::Held => null,
            AssemblyStatus::Cancelled => $wasCalled ? AssemblyNoticeKind::Cancelled : null,
            AssemblyStatus::Called => match (true) {
                ! $announced instanceof self || ! $wasCalled => AssemblyNoticeKind::Called,
                $this->changesFrom($announced) !== [] => AssemblyNoticeKind::Changed,
                default => null,
            },
        };
    }

    /**
     * What is different from $before, in the order notices list it. Instants are compared to the
     * minute, as they are written.
     *
     * @return list<AssemblyPlanField>
     */
    public function changesFrom(self $before): array
    {
        return array_values(array_filter(AssemblyPlanField::cases(), fn (AssemblyPlanField $field): bool => match ($field) {
            AssemblyPlanField::HeldAt => ! self::sameMinute($this->heldAt, $before->heldAt),
            AssemblyPlanField::SecondCallAt => ! self::sameMinute($this->secondCallAt, $before->secondCallAt),
            AssemblyPlanField::Place => $this->place !== $before->place,
            AssemblyPlanField::OnlineUrl => $this->onlineUrl !== $before->onlineUrl,
        }));
    }

    /** Two that are missing are the same */
    public static function sameMinute(?DateTimeImmutable $one, ?DateTimeImmutable $other): bool
    {
        if (! $one instanceof DateTimeImmutable || ! $other instanceof DateTimeImmutable) {
            return $one === $other;
        }

        return intdiv($one->getTimestamp(), 60) === intdiv($other->getTimestamp(), 60);
    }

    /** What a notice may carry of it: everything but the link */
    public function told(): ToldAssembly
    {
        return new ToldAssembly($this->kind, $this->heldAt, $this->secondCallAt, $this->place, $this->onlineUrl !== null);
    }

    /** Its last call has started, or it is over */
    public function isPast(DateTimeImmutable $now): bool
    {
        return $this->told()->isPast($now);
    }

    /** The same first call, and a second one it did not have or at another time */
    public function hasAnotherSecondCallThan(self $before): bool
    {
        return $this->secondCallAt instanceof DateTimeImmutable
            && self::sameMinute($this->heldAt, $before->heldAt)
            && ! self::sameMinute($this->secondCallAt, $before->secondCallAt);
    }

    /**
     * Whether calling this one off is told by it, and not by the one members were told of: the portal
     * already showed it, and its last call is later. Not when its first call is another one while theirs is still to come: they look for the
     * date they know. Nor without a second call on either side: only the date they know counts then.
     */
    public function replacesWhenCalledOff(self $known, DateTimeImmutable $now): bool
    {
        return ($this->secondCallAt instanceof DateTimeImmutable || $known->secondCallAt instanceof DateTimeImmutable)
            && $this->told()->lastCallAt() > $known->told()->lastCallAt()
            && (self::sameMinute($this->heldAt, $known->heldAt) || $known->isPast($now));
    }

    /** One of its calls starts after now and by then */
    public function startsBetween(DateTimeImmutable $now, DateTimeInterface $instant): bool
    {
        return array_any([$this->heldAt, $this->secondCallAt], static fn (?DateTimeImmutable $call): bool => $call instanceof DateTimeImmutable && $call > $now && $call <= $instant);
    }

    public function called(): self
    {
        return $this->as(AssemblyStatus::Called);
    }

    public function cancelled(): self
    {
        return $this->as(AssemblyStatus::Cancelled);
    }

    private function as(AssemblyStatus $status): self
    {
        return new self($this->kind, $this->heldAt, $this->secondCallAt, $this->place, $this->onlineUrl, $status);
    }
}
