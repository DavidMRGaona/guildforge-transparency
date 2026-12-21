<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * The articles found, the matches the engine counted (`more` when not all are listed) and whether
 * the search failed (then nothing is listed).
 */
final readonly class RuleSearchResultDTO
{
    /**
     * @param  list<RuleSearchHitDTO>  $hits
     */
    public function __construct(
        public array $hits,
        public bool $more,
        public bool $failed,
    ) {}

    public static function failed(): self
    {
        return new self([], false, true);
    }

    /**
     * @return array{hits: list<array{title: string, url: string, meta: string|null, snippet: list<array{text: string, match: bool}>}>, more: bool, failed: bool}
     */
    public function toArray(): array
    {
        return [
            'hits' => array_map(static fn (RuleSearchHitDTO $hit): array => $hit->toArray(), $this->hits),
            'more' => $this->more,
            'failed' => $this->failed,
        ];
    }
}
