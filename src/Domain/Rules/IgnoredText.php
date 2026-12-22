<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Rules;

/**
 * Lines of a pasted text that belong to no article, all in one place: before the first heading or
 * article (the document's own title, a preamble), right after a heading, or headings with no
 * article under them.
 */
final readonly class IgnoredText
{
    /**
     * @param  string|null  $after  the heading or article they come after; null before anything was recognised
     * @param  list<string>  $lines  the first ones, for the preview
     * @param  int  $count  how many lines in all
     */
    public function __construct(
        public ?string $after,
        public array $lines,
        public int $count,
    ) {}
}
