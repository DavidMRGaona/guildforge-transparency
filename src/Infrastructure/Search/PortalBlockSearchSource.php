<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Search;

use App\Application\Search\Contracts\ChecksSearchHits;
use App\Application\Search\Contracts\IndexedSearchSourceInterface;
use App\Application\Search\DTOs\SearchDocumentDTO;
use App\Domain\Search\Enums\SearchAudience;
use Modules\Transparency\Application\Services\PortalAccessInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;

/**
 * The blocks of the portal that say something about the association, one document each that opens the
 * portal at the block. PortalBlockSearchTexts says what each one is found by, and never by the names
 * of the board, a figure or an amount. What each member sends to the board is never here.
 *
 * Every hit is checked again when read: whoever is searching reads the block, and it has something
 * to show now, which for the fees and the number of members only their own module can tell.
 */
final readonly class PortalBlockSearchSource implements ChecksSearchHits, IndexedSearchSourceInterface
{
    public const string TYPE = 'transparency.portal';

    /** Those it offers; the assemblies, the documents and the rules have sources of their own */
    public const array BLOCKS = [
        PortalBlock::Association,
        PortalBlock::Board,
        PortalBlock::MemberCount,
        PortalBlock::Fees,
        PortalBlock::Grants,
    ];

    public function __construct(
        private PortalAccessInterface $access,
        private PortalBlockSearchTexts $texts,
        private BlockSearchAudience $audience,
    ) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return (string) __('transparency::messages.portal.search.label');
    }

    public function itemLabel(): string
    {
        return (string) __('transparency::messages.portal.search.item');
    }

    public function pastLabel(): ?string
    {
        return null;
    }

    public function document(string $id): ?SearchDocumentDTO
    {
        $block = $this->blockOf($id);

        return $block instanceof PortalBlock ? $this->toDocument($block) : null;
    }

    public function documents(): iterable
    {
        foreach (self::BLOCKS as $block) {
            $document = $this->toDocument($block);

            if ($document instanceof SearchDocumentDTO) {
                yield $document;
            }
        }
    }

    public function visibleSearchHits(array $ids, ?object $user): array
    {
        $reader = $this->access->readerOf($user);

        return array_values(array_filter($ids, function (string $id) use ($reader): bool {
            $block = $this->blockOf($id);

            return $block instanceof PortalBlock && $this->access->reads($reader, $block) && $this->texts->hasSomethingToShow($block);
        }));
    }

    private function blockOf(string $id): ?PortalBlock
    {
        return array_find(self::BLOCKS, static fn (PortalBlock $block): bool => $block->value === $id);
    }

    private function toDocument(PortalBlock $block): ?SearchDocumentDTO
    {
        $audience = $this->audience->of($block);
        // Nor is one stored with nothing to show: the counts of the search would tell of it
        $text = $audience instanceof SearchAudience && $this->texts->hasSomethingToShow($block) ? $this->texts->of($block) : null;

        if (! $audience instanceof SearchAudience || $text === null) {
            return null;
        }

        return new SearchDocumentDTO(
            id: $block->value,
            title: $block->label(),
            body: $text,
            url: route('transparency.index', absolute: false).'#'.$this->anchor($block),
            keywords: (string) __('transparency::messages.portal.search.keywords.'.$block->value),
            audience: $audience,
        );
    }

    /** Ids of the page: the headings of the blocks and, within the one they share, each of the figures */
    private function anchor(PortalBlock $block): string
    {
        return match ($block) {
            PortalBlock::MemberCount => 'transparency-member-count',
            PortalBlock::Fees => 'transparency-fees',
            default => 'transparency-'.$block->value.'-title',
        };
    }
}
