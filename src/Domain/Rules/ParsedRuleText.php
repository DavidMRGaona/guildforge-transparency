<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Rules;

/**
 * What the parser found in a pasted text of the rules, in order, and what the board should look at
 * before keeping it: text that belongs to no article, numbers repeated, out of order or skipped,
 * articles without text and paragraphs too long to be shown whole.
 */
final readonly class ParsedRuleText
{
    /**
     * @param  non-empty-list<ParsedArticle>  $articles
     * @param  list<IgnoredText>  $ignored  the first places where text was left out
     * @param  int  $moreIgnoredLines  lines left out in further places
     * @param  list<string>  $repeatedLabels  labels found more than once
     * @param  list<NumberingGap>  $numberingGaps  numbers that do not follow the one before
     * @param  list<string>  $emptyArticles  labels of articles without any text
     * @param  list<string>  $longParagraphs  labels of articles with a paragraph longer than ArticleBody::MAX_BLOCK_LENGTH
     */
    public function __construct(
        public array $articles,
        public array $ignored,
        public int $moreIgnoredLines,
        public array $repeatedLabels,
        public array $numberingGaps,
        public array $emptyArticles,
        public array $longParagraphs,
    ) {}

    /**
     * How many headings (titles, chapters, sections) the articles are grouped under.
     */
    public function headingCount(): int
    {
        $headings = [];

        foreach ($this->articles as $article) {
            foreach (array_keys($article->headings) as $level) {
                $headings[implode("\n", array_slice($article->headings, 0, $level + 1))] = true;
            }
        }

        return count($headings);
    }
}
