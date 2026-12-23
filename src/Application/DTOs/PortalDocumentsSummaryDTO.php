<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * The published documents as the portal sums them up when they are many: the latest ones and how
 * many there are of each type. The rest are on their own page.
 */
final readonly class PortalDocumentsSummaryDTO
{
    /**
     * @param  list<PortalDocumentDTO>  $latest  by the date of the document
     * @param  list<DocumentTypeCountDTO>  $types  in the association's order
     */
    public function __construct(
        public int $total,
        public array $latest,
        public array $types,
    ) {}

    /**
     * @return array{total: int, latest: list<array<string, mixed>>, types: list<array{type: string, label: string, count: int}>}
     */
    public function toArray(): array
    {
        return [
            'total' => $this->total,
            'latest' => array_map(static fn (PortalDocumentDTO $document): array => $document->toArray(), $this->latest),
            'types' => array_map(static fn (DocumentTypeCountDTO $type): array => $type->toArray(), $this->types),
        ];
    }
}
