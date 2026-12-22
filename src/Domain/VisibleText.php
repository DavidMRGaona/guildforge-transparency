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
    /** One character that is drawn by itself, anywhere in the text */
    private const string CHARACTER = '/[^\p{Cc}\p{Cf}\p{Z}\p{M}]/u';

    public static function isIn(string $text): bool
    {
        return preg_match(self::CHARACTER, $text) === 1;
    }

    /** The text as it is, or empty when there is nothing to see in it */
    public static function orEmpty(string $text): string
    {
        return self::isIn($text) ? $text : '';
    }
}
