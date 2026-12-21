<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain;

/**
 * Limits of a grant record.
 */
final class GrantRules
{
    public const int GRANTOR_MAX_LENGTH = 150;

    public const int PURPOSE_MAX_LENGTH = 250;

    public const int YEAR_MIN = 1900;

    /** Not blank, and no control or invisible formatting characters (they could disguise a name) */
    public const string PLAIN_TEXT_PATTERN = '/^(?=.*\S)[^\p{Cc}\p{Cf}]+$/uD';

    /** A grant may be recorded for the coming year: it is often resolved before it starts */
    public static function latestYear(int $currentYear): int
    {
        return $currentYear + 1;
    }
}
