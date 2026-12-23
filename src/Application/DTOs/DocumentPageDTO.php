<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * One page of the published documents a member looks for, newest first and by year, with what they
 * can be filtered by.
 */
final readonly class DocumentPageDTO
{
    /**
     * @param  list<array{year: int, documents: list<PortalDocumentDTO>}>  $years
     * @param  list<DocumentTypeCountDTO>  $types  those with published documents, whatever is looked for
     * @param  list<int>  $allYears  those with published documents, newest first
     */
    public function __construct(
        /** How many match, not only those of this page */
        public int $total,
        /** The last one when a later one was asked for */
        public int $page,
        /** At least 1, also with none */
        public int $pages,
        public array $years,
        public array $types,
        public array $allYears,
        public string $text,
        /** Null too when the one asked for has no published document */
        public ?string $type,
        public ?int $year,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'total' => $this->total,
            'page' => $this->page,
            'pages' => $this->pages,
            'years' => array_map(static fn (array $year): array => [
                'year' => $year['year'],
                'documents' => array_map(static fn (PortalDocumentDTO $document): array => $document->toArray(), $year['documents']),
            ], $this->years),
            'filters' => [
                'text' => $this->text,
                'type' => $this->type,
                'year' => $this->year,
                'types' => array_map(static fn (DocumentTypeCountDTO $type): array => $type->toArray(), $this->types),
                'years' => $this->allYears,
            ],
        ];
    }
}
