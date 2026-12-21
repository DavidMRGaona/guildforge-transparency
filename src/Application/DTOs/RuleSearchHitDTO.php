<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * One article found: its name with the rules it belongs to, the address that opens it, a short line
 * (the version, or the assembly a proposal is for) and the text around the match, as plain pieces.
 */
final readonly class RuleSearchHitDTO
{
    /**
     * @param  list<array{text: string, match: bool}>  $snippet
     */
    public function __construct(
        public string $title,
        public string $url,
        public ?string $meta,
        public array $snippet,
    ) {}

    /**
     * @return array{title: string, url: string, meta: string|null, snippet: list<array{text: string, match: bool}>}
     */
    public function toArray(): array
    {
        return ['title' => $this->title, 'url' => $this->url, 'meta' => $this->meta, 'snippet' => $this->snippet];
    }
}
