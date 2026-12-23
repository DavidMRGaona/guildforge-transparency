<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * A type with published documents and how many it has.
 */
final readonly class DocumentTypeCountDTO
{
    public function __construct(
        public DocumentTypeDTO $type,
        public int $documents,
    ) {}

    /**
     * @return array{type: string, label: string, count: int}
     */
    public function toArray(): array
    {
        return ['type' => $this->type->key, 'label' => $this->type->groupName, 'count' => $this->documents];
    }
}
