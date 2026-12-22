<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use Modules\Transparency\Domain\LatestDay;

/**
 * The assemblies already held as the portal lays them out: the latest one apart and the earlier
 * ones by year, newest first. There is always at least one: without any there is no block.
 */
final readonly class HeldAssembliesDTO
{
    /**
     * @param  list<HeldAssemblyDTO>  $earlier  newest first
     */
    public function __construct(
        public HeldAssemblyDTO $latest,
        public array $earlier,
    ) {}

    /**
     * @return array{latest: array<string, mixed>, earlier: list<array{year: int, assemblies: list<array<string, mixed>>}>}
     */
    public function toArray(): array
    {
        $years = [];

        foreach ($this->earlier as $assembly) {
            $years[$assembly->year][] = $assembly->toArray();
        }

        return [
            'latest' => $this->latest->toArray(),
            'earlier' => array_map(
                static fn (int $year, array $assemblies): array => ['year' => $year, 'assemblies' => $assemblies],
                array_keys($years),
                array_values($years),
            ),
        ];
    }

    /** Display-zone day of the last change to any of them, `Y-m-d`; never sent with them */
    public function updatedOn(): ?string
    {
        return LatestDay::of(...array_map(static fn (HeldAssemblyDTO $assembly): ?string => $assembly->updatedOn, [$this->latest, ...$this->earlier]));
    }
}
