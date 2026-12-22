<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use Modules\Transparency\Domain\LatestDay;

/**
 * The grants of one year with their totals. The received total exists only when at least one of
 * them has a received amount: otherwise nothing was recorded, which is not the same as zero.
 */
final readonly class PortalGrantYearDTO
{
    /**
     * @param  list<PortalGrantDTO>  $grants
     */
    public function __construct(
        public int $year,
        public int $awardedCents,
        public ?int $receivedCents,
        public array $grants,
    ) {}

    /**
     * @return array{year: int, awardedCents: int, receivedCents: int|null, grants: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'year' => $this->year,
            'awardedCents' => $this->awardedCents,
            'receivedCents' => $this->receivedCents,
            'grants' => array_map(static fn (PortalGrantDTO $grant): array => $grant->toArray(), $this->grants),
        ];
    }

    /** Display-zone day of the last change to any of them, `Y-m-d`; never sent with them */
    public function updatedOn(): ?string
    {
        return LatestDay::of(...array_map(static fn (PortalGrantDTO $grant): ?string => $grant->updatedOn, $this->grants));
    }
}
