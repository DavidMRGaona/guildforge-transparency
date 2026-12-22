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

    /** It has started, or it is over */
    public function isPast(DateTimeImmutable $now): bool
    {
        return $this->heldAt <= $now;
    }
}
