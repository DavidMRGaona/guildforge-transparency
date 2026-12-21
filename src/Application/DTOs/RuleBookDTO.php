<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use Modules\Transparency\Domain\Enums\RuleKind;

/**
 * The page of one kind of rules: the published versions to choose from, the one shown and its
 * articles in order. `isDefault` tells whether the version shown is the one the page opens with
 * (in force, else the proposal), so a link to it needs no version.
 */
final readonly class RuleBookDTO
{
    /**
     * @param  list<RuleVersionSummaryDTO>  $versions
     * @param  list<array{anchor: string, label: string, title: string|null, headings: list<string>, blocks: list<array<string, mixed>>}>  $articles
     */
    public function __construct(
        public RuleKind $kind,
        public array $versions,
        public ?RuleVersionSummaryDTO $current,
        public bool $isDefault,
        public array $articles,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'versions' => array_map(static fn (RuleVersionSummaryDTO $version): array => $version->toArray(), $this->versions),
            'current' => $this->current?->toArray(),
            'isDefault' => $this->isDefault,
            'articles' => $this->articles,
        ];
    }
}
