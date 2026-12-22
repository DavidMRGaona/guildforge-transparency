<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Unit;

use Modules\Transparency\Domain\ValueObjects\OneLineText;
use Modules\Transparency\Domain\ValueObjects\ParagraphText;
use Modules\Transparency\Domain\VisibleText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Whether there is anything to see in a text, whatever Unicode calls the characters that draw nothing.
 */
final class VisibleTextTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function nothingToSee(): array
    {
        return [
            'empty' => [''],
            'spaces' => ["  \u{00A0}\u{2003}"],
            'line breaks' => ["\n\t"],
            'zero-width characters' => ["\u{200B}\u{2060}\u{FEFF}"],
            'variation selector' => ["\u{FE0F}"],
            'loose accent' => ["\u{0301}"],
            // Letters and symbols to Unicode, and the ones used to pass an empty text off as written
            'hangul filler' => ["\u{3164}"],
            'hangul leading filler' => ["\u{115F}"],
            'hangul vowel filler' => ["\u{1160}"],
            'half-width hangul filler' => ["\u{FFA0}"],
            'blank braille' => ["\u{2800}"],
            'reserved, ignored when drawn' => ["\u{2065}\u{FFF0}\u{FFF8}"],
            'several together' => ["\u{3164} \u{2800}\u{FE0F}"],
        ];
    }

    #[DataProvider('nothingToSee')]
    public function test_a_text_with_nothing_to_see_is_empty(string $text): void
    {
        $this->assertFalse(VisibleText::isIn($text));
        $this->assertSame('', VisibleText::orEmpty($text));
        $this->assertSame('', OneLineText::clean($text, 50));
        $this->assertSame('', ParagraphText::clean($text, 50));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function something(): array
    {
        return [
            'letters' => ['Elección de la junta'],
            'one digit' => ['0'],
            'a dash' => ['—'],
            'a heart with its selector' => ["\u{2764}\u{FE0F}"],
            'a flag' => ["\u{1F1EA}\u{1F1F8}"],
            'korean' => ['한국'],
            'braille' => ["\u{2801}"],
            'a family' => ["\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}"],
            // Newer than some versions of the library that reads the pattern: unknown is not invisible
            'an unassigned emoji' => ["\u{1FAFF}"],
            'a filler next to a letter' => ["\u{3164}a"],
        ];
    }

    #[DataProvider('something')]
    public function test_a_text_with_something_to_see_stays_as_it_is(string $text): void
    {
        $this->assertTrue(VisibleText::isIn($text));
        $this->assertSame($text, VisibleText::orEmpty($text));
    }
}
