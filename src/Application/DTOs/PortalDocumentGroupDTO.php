<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use Modules\Transparency\Domain\LatestDay;

/**
 * The published documents of one type, newest first. A type without documents has no group.
 */
final readonly class PortalDocumentGroupDTO
{
    /**
     * @param  list<PortalDocumentDTO>  $documents
     */
    public function __construct(
        public DocumentTypeDTO $type,
        public array $documents,
    ) {}

    /**
     * @return array{type: string, label: string, byFiscalYear: bool, documents: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->key,
            'label' => $this->type->groupName,
            'byFiscalYear' => $this->type->byFiscalYear,
            'documents' => array_map(static fn (PortalDocumentDTO $document): array => $document->toArray(), $this->documents),
        ];
    }

    /** Display-zone day of the last change to any of them, `Y-m-d`; never sent with them */
    public function updatedOn(): ?string
    {
        return LatestDay::of(...array_map(static fn (PortalDocumentDTO $document): ?string => $document->updatedOn, $this->documents));
    }
}
