<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Rules;

use App\Domain\Text\LinkedPlainText;

/**
 * An article's text, as RuleTextParser writes it: paragraphs apart by a blank line; list items one
 * per line, starting with a marker (`-`, `•`, `a)`, `1.`, `1-`, `2.º`, `ii)`…). The portal draws it as
 * blocks of text and links (only http/https), never as HTML.
 */
final class ArticleBody
{
    /** Characters (code points) of one block drawn at most */
    public const int MAX_BLOCK_LENGTH = 20_000;

    private const string ITEM = '/^(?<marker>[-•*–·]|(?:\p{L}|\d{1,2}|[ivx]{1,5})[).]|\p{L}\.[-–]|\d{1,2}\.\s?[-–]|\d{1,2}[-–](?!\s+\d)|\d{1,2}\.?\s?[ºª°]\.?[-–]?)\s+(?<text>.*)$/iu';

    /** «o», as word processors write the bullet of the second level: only after another item, since it is a word too */
    private const string ITEM_O = '/^(?<marker>o)\s+(?<text>[«"“¿¡]?\p{Lu}.*)$/u';

    private const array BULLETS = ['-', '•', '*', '–', '·'];

    /**
     * @return list<array{type: 'paragraph', lines: list<list<array{text: string, href: string|null}>>}|array{type: 'list', items: list<array{marker: string|null, lines: list<list<array{text: string, href: string|null}>>}>}>
     */
    public static function blocks(string $body): array
    {
        /** @var list<array{type: 'paragraph', lines: list<list<array{text: string, href: string|null}>>}|array{type: 'list', items: list<array{marker: string|null, lines: list<list<array{text: string, href: string|null}>>}>}> $blocks */
        $blocks = [];

        foreach (preg_split('/\n{2,}/', trim($body)) ?: [] as $chunk) {
            $paragraph = [];
            $items = [];

            foreach (explode("\n", $chunk) as $line) {
                if (preg_match(self::ITEM, $line, $parts) === 1 || ($items !== [] && preg_match(self::ITEM_O, $line, $parts) === 1)) {
                    if ($paragraph !== []) {
                        $blocks[] = self::paragraph($paragraph);
                        $paragraph = [];
                    }
                    $items[] = [
                        'marker' => in_array($parts['marker'], self::BULLETS, true) ? null : $parts['marker'],
                        'lines' => LinkedPlainText::lines($parts['text'], self::MAX_BLOCK_LENGTH),
                    ];

                    continue;
                }

                if ($items !== []) {
                    $blocks[] = self::list($items);
                    $items = [];
                }
                if (trim($line) !== '') {
                    $paragraph[] = $line;
                }
            }

            if ($paragraph !== []) {
                $blocks[] = self::paragraph($paragraph);
            }
            if ($items !== []) {
                $blocks[] = self::list($items);
            }
        }

        return $blocks;
    }

    /**
     * @param  list<array{marker: string|null, lines: list<list<array{text: string, href: string|null}>>}>  $items
     * @return array{type: 'list', items: list<array{marker: string|null, lines: list<list<array{text: string, href: string|null}>>}>}
     */
    private static function list(array $items): array
    {
        return ['type' => 'list', 'items' => $items];
    }

    /**
     * @param  non-empty-list<string>  $lines
     * @return array{type: 'paragraph', lines: list<list<array{text: string, href: string|null}>>}
     */
    private static function paragraph(array $lines): array
    {
        return ['type' => 'paragraph', 'lines' => LinkedPlainText::lines(implode("\n", $lines), self::MAX_BLOCK_LENGTH)];
    }
}
