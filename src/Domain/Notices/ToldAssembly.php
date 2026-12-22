<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Notices;

use DateTimeImmutable;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyPlanField;

/**
 * An assembly as a notice names it: its kind, date, second call and place, and whether it can be
 * attended online, never the link itself.
 */
final readonly class ToldAssembly
{
    public function __construct(
        public AssemblyKind $kind,
        public DateTimeImmutable $heldAt,
        public ?DateTimeImmutable $secondCallAt,
        public ?string $place,
        public bool $online,
    ) {}

    /**
     * One queued in a notice before there were second calls has none
     *
     * @param  array<string, mixed>  $data
     */
    public function __unserialize(array $data): void
    {
        foreach ([...['secondCallAt' => null], ...$data] as $property => $value) {
            $this->{$property} = $value;
        }
    }

    /**
     * What is different from $before, in the order notices list it.
     *
     * @param  bool  $linkReplaced  whether the link was another one then
     * @return list<AssemblyPlanField>
     */
    public function changesFrom(self $before, bool $linkReplaced): array
    {
        return array_values(array_filter(AssemblyPlanField::cases(), fn (AssemblyPlanField $field): bool => match ($field) {
            AssemblyPlanField::HeldAt => ! AssemblyPlan::sameMinute($this->heldAt, $before->heldAt),
            AssemblyPlanField::SecondCallAt => ! AssemblyPlan::sameMinute($this->secondCallAt, $before->secondCallAt),
            AssemblyPlanField::Place => $this->place !== $before->place,
            AssemblyPlanField::OnlineUrl => $this->online !== $before->online || ($this->online && $linkReplaced),
        }));
    }

    /** The second call when it has one: until it starts, members may still have to go */
    public function lastCallAt(): DateTimeImmutable
    {
        return $this->secondCallAt ?? $this->heldAt;
    }

    /** Its last call has started, or it is over */
    public function isPast(DateTimeImmutable $now): bool
    {
        return $this->lastCallAt() <= $now;
    }

    /**
     * It is too late to tell members it changed: the last call has started, the one they knew or the
     * one left, whichever is later. So they hear that a second call was added, brought forward or taken
     * away once the first one has started. With no second call on either side only its own date counts.
     */
    public function isPastSince(self $known, DateTimeImmutable $now): bool
    {
        $hasSecondCall = $this->secondCallAt instanceof DateTimeImmutable || $known->secondCallAt instanceof DateTimeImmutable;

        return $this->isPast($now) && (! $hasSecondCall || $known->isPast($now));
    }
}
