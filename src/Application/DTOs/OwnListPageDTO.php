<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * One page of what a member sent to the board: the pending ones first and then the last answered.
 *
 * @template-covariant TItem of OwnDocumentRequestDTO|OwnAgendaProposalDTO
 */
final readonly class OwnListPageDTO
{
    /**
     * @param  list<TItem>  $items
     */
    public function __construct(
        public array $items,
        /** From 1; the last one when a later one was asked for */
        public int $page,
        /** At least 1, also with none sent */
        public int $pages,
        /** Display-zone day of the last change to any of them, not only those of this page, `Y-m-d`; never sent with it */
        public ?string $updatedOn = null,
    ) {}

    /** Whether the member never sent any: a page of a list with some always has them */
    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * @return array{items: list<array<string, mixed>>, page: int, pages: int}
     */
    public function toArray(): array
    {
        return [
            'items' => array_map(static fn (OwnDocumentRequestDTO|OwnAgendaProposalDTO $item): array => $item->toArray(), $this->items),
            'page' => $this->page,
            'pages' => $this->pages,
        ];
    }
}
