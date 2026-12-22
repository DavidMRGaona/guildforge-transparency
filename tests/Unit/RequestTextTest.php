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

    /**
     * Zero-width characters are not taken out (they join emoji), but alone they say nothing
     */
    public function test_a_text_with_nothing_to_see_is_empty(): void
    {
        foreach (["\u{200B}", "\u{200B} \u{2060}\n\u{FEFF}", "\u{200D}\u{00AD}", "\u{FE0F}", str_repeat("\u{200B}", 20).'cut off'] as $invisible) {
            $this->assertSame('', RequestText::line($invisible, 10)->value);
            $this->assertSame('', RequestText::paragraphs($invisible, 10)->value);
            $this->assertTrue(RequestText::paragraphs($invisible, 10)->isEmpty());
        }

        $family = "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}";
        $this->assertSame($family, RequestText::line($family)->value);
        $this->assertSame('?', RequestText::paragraphs('?', 10)->value);
    }

    public function test_html_stays_text(): void
    {
        $this->assertSame('<b>x</b>', RequestText::line('<b>x</b>')->value);
    }
}
