<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Unit;

use Modules\Transparency\Domain\ValueObjects\Introduction;
use PHPUnit\Framework\TestCase;

final class IntroductionTest extends TestCase
{
    public function test_it_keeps_the_text_as_written_with_unix_line_breaks_and_without_outer_blanks(): void
    {
        $this->assertSame("Uno\n\nDos", Introduction::fromInput("  Uno\r\n\r\nDos \n")->text);
    }

    public function test_it_drops_control_and_direction_characters(): void
    {
        $this->assertSame('ab c', Introduction::fromInput("a\u{0007}b\u{202E} c\u{2066}")->text);
    }

    public function test_nothing_written_is_empty(): void
    {
        $this->assertTrue(Introduction::fromInput(null)->isEmpty());
        $this->assertTrue(Introduction::fromInput("  \n ")->isEmpty());
        $this->assertTrue(Introduction::fromInput("\u{FE0F}\n\u{0301}")->isEmpty());
        $this->assertSame([], Introduction::fromInput('')->lines());
    }

    public function test_it_is_cut_to_the_limit(): void
    {
        $this->assertSame(Introduction::MAX_LENGTH, mb_strlen(Introduction::fromInput(str_repeat('ñ', Introduction::MAX_LENGTH + 10))->text));
    }

    public function test_lines_are_text_and_links_never_html(): void
    {
        $lines = Introduction::fromInput("<b>Hola</b>\nVer https://example.org y javascript:alert(1)")->lines();

        $this->assertSame([
            [['text' => '<b>Hola</b>', 'href' => null]],
            [
                ['text' => 'Ver ', 'href' => null],
                ['text' => 'https://example.org', 'href' => 'https://example.org'],
                ['text' => ' y javascript:alert(1)', 'href' => null],
            ],
        ], $lines);
    }
}
