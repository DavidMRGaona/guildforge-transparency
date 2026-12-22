<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Unit\Rules;

use Modules\Transparency\Domain\Rules\ArticleBody;
use PHPUnit\Framework\TestCase;

/**
 * An article's text as the portal draws it: paragraphs and simple lists, with links only for
 * http/https addresses, never HTML.
 */
final class ArticleBodyTest extends TestCase
{
    public function test_paragraphs_and_lists_become_blocks(): void
    {
        $blocks = ArticleBody::blocks("Son fines de la asociación:\n\na) Promover el rol;\n- Jugar en https://example.org.\n\nLo demás, <b>en asamblea</b>.");

        $this->assertSame([
            ['type' => 'paragraph', 'lines' => [[['text' => 'Son fines de la asociación:', 'href' => null]]]],
            ['type' => 'list', 'items' => [
                ['marker' => 'a)', 'lines' => [[['text' => 'Promover el rol;', 'href' => null]]]],
                ['marker' => null, 'lines' => [[
                    ['text' => 'Jugar en ', 'href' => null],
                    ['text' => 'https://example.org', 'href' => 'https://example.org'],
                    ['text' => '.', 'href' => null],
                ]]],
            ]],
            // Written HTML stays text
            ['type' => 'paragraph', 'lines' => [[['text' => 'Lo demás, <b>en asamblea</b>.', 'href' => null]]]],
        ], $blocks);
    }

    public function test_numbered_items_keep_their_marker(): void
    {
        $blocks = ArticleBody::blocks("1. Primero.\n2.º Segundo.\nii) Tercero.");

        $this->assertSame(['1.', '2.º', 'ii)'], array_column($blocks[0]['items'] ?? [], 'marker'));
    }

    public function test_an_o_is_a_marker_only_after_another_item(): void
    {
        $markers = static fn (string $body): array => array_map(static fn (array $block): ?array => isset($block['items']) ? array_column($block['items'], 'marker') : null, ArticleBody::blocks($body));

        $this->assertSame([[null, 'o', 'o']], $markers("- Leves\no Llegar tarde.\no Hacer ruido."));
        $this->assertSame([null], $markers('o Llegar tarde.'));
        $this->assertSame([null], $markers("Son faltas\no Llegar tarde."));
        $this->assertSame(['a.-', 'b.-', '1.º-'], $markers("a.- Uno.\nb.- Dos.\n1.º- Tres.")[0]);
    }

    public function test_an_empty_text_has_no_blocks(): void
    {
        $this->assertSame([], ArticleBody::blocks(''));
    }
}
