<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Rules;

/**
 * One article (or disposition) found in a pasted text of the rules.
 */
final readonly class ParsedArticle
{
    /**
     * @param  list<string>  $headings  the titles, chapters and sections it belongs to, outermost first («Título I. Disposiciones generales»)
     * @param  string  $label  how it is named («Artículo 12 bis», «Disposición final»)
     * @param  string|null  $number  the article's number as written («12 bis», «primero»); null for dispositions
     * @param  string|null  $title  its title, without the final full stop
     * @param  string  $body  plain text: paragraphs apart by a blank line, list items one per line (see ArticleBody)
     * @param  string  $anchor  stable fragment of its address, unique in its version («articulo-12-bis»)
     */
    public function __construct(
        public array $headings,
        public string $label,
        public ?string $number,
        public ?string $title,
        public string $body,
        public string $anchor,
    ) {}
}
