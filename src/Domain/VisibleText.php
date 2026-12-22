<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain;

/**
 * Whether a cleaned text shows anything. Blanks, zero-width characters and loose marks (an accent
 * or a variation selector with no letter under it) draw nothing: a text made of them would be kept
 * and shown as a blank line. Inside a text with something to see they stay, since they join emoji
 * and accents.
 */
final class VisibleText
{
    /**
     * One character that is drawn by itself, anywhere in the text. The fillers of hangul, the blank
     * braille pattern and some reserved characters draw nothing either, though Unicode files them as
     * letters, symbols or unassigned. Not `\p{C}`: it would refuse emoji newer than the library.
     */
    private const string CHARACTER = '/[^\p{Cc}\p{Cf}\p{Z}\p{M}\x{115F}\x{1160}\x{3164}\x{FFA0}\x{2800}\x{2065}\x{FFF0}-\x{FFF8}]/u';

    /**
     * What takes no part in how a text reads: format characters, variation selectors, joiners,
     * fillers and the code points Unicode reserves to be ignored. Not the blanks, which part words,
     * nor the accents, which are seen.
     */
    private const string UNDRAWN = '/[\p{Cf}\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{2065}\x{2800}\x{3164}\x{FE00}-\x{FE0F}\x{FFA0}\x{FFF0}-\x{FFF8}\x{E0000}-\x{E0FFF}]+/u';

    public static function isIn(string $text): bool
    {
        return preg_match(self::CHARACTER, $text) === 1;
    }

    /** The text as it is, or empty when there is nothing to see in it */
    public static function orEmpty(string $text): string
    {
        return self::isIn($text) ? $text : '';
    }

    /** The text as it reads, to compare it: never the one to keep, since emoji and scripts need what goes */
    public static function withoutUndrawn(string $text): string
    {
        return (string) preg_replace(self::UNDRAWN, '', $text);
    }
}
