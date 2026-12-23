<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain;

use Normalizer;

/**
 * Limits of the types of document.
 */
final class DocumentTypeRules
{
    /** Types at most, the platform's and those no longer used included */
    public const int MAX_TYPES = 30;

    /** Characters (code points) at most of a name and of a group's name */
    public const int NAME_MAX_LENGTH = 60;

    /** Characters (code points) at most of what an own type is said to be for */
    public const int DESCRIPTION_MAX_LENGTH = 120;

    /** What the key of an own type starts with, so it never meets one the platform brings later */
    public const string OWN_KEY_PREFIX = 'own_';

    /** A name to compare it with others: two that read the same, whatever their capitals, are one */
    public static function comparable(string $name): string
    {
        return mb_strtolower(VisibleText::withoutUndrawn(self::composed($name)));
    }

    /** Each accent in one character with its letter (NFC), however it was written */
    public static function composed(string $name): string
    {
        $name = mb_scrub($name, 'UTF-8');
        $composed = Normalizer::normalize($name, Normalizer::FORM_C);

        return $composed === false ? $name : $composed;
    }
}
