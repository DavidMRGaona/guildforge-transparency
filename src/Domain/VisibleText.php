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
    /** One character that is drawn by itself, to be looked for anywhere in the text */
    public const string CHARACTER = '[^\p{Cc}\p{Cf}\p{Z}\p{M}]';

    /** The text as it is, or empty when there is nothing to see in it */
    public static function orEmpty(string $text): string
    {
        return preg_match('/'.self::CHARACTER.'/u', $text) === 1 ? $text : '';
    }
}
