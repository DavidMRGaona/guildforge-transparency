<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Unit;

use Modules\Transparency\Domain\ValueObjects\RequestText;
use PHPUnit\Framework\TestCase;

final class RequestTextTest extends TestCase
{
    public function test_a_line_loses_controls_and_bidi_marks_and_collapses_its_blanks(): void
    {
        $text = RequestText::line("  Acta\u{202E}\u{0007} de\n\t2024  ");

        $this->assertSame('Acta de 2024', $text->value);
    }

    public function test_a_line_is_cut_in_code_points(): void
    {
        $this->assertSame(str_repeat('ñ', 5), RequestText::line(str_repeat('ñ', 9), 5)->value);
    }

    public function test_paragraphs_keep_line_breaks_but_not_long_runs_of_them(): void
    {
        $text = RequestText::paragraphs("Uno\r\ndos\n\n\n\n\ntres\u{200F}", 100);

        $this->assertSame("Uno\ndos\n\ntres", $text->value);
    }

    public function test_only_invisible_characters_is_empty(): void
    {
        $this->assertTrue(RequestText::line("\u{202E}\u{0007}  ")->isEmpty());
        $this->assertTrue(RequestText::paragraphs(null, 10)->isEmpty());
    }

    public function test_html_stays_text(): void
    {
        $this->assertSame('<b>x</b>', RequestText::line('<b>x</b>')->value);
    }
}
