<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\ValueObjects;

/**
 * A short plain text on one line, as the archive keeps titles and descriptions: never HTML (it is
 * always drawn as text), without control or format characters (bidi marks, zero-width spaces) that
 * could make it read as something else, blank runs collapsed and cut to a length in code points.
 */
final class OneLineText
{
    public static function clean(?string $text, int $maxLength): string
    {
        $text = mb_scrub($text ?? '', 'UTF-8');
        // Format characters vanish; controls (line breaks and tabs included) part words
        $text = (string) preg_replace('/\p{Cf}+/u', '', $text);
        $text = (string) preg_replace('/[\p{Cc}\s]+/u', ' ', $text);

        return trim(mb_substr(trim($text), 0, $maxLength));
    }
}
