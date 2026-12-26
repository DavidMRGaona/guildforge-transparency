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

    /** The amounts of the treasury are read every hour: after this long without reading them, their day is told */
    public const int AMOUNTS_STALE_AFTER_HOURS = 24;

    /** A grant may be recorded for the coming year: it is often resolved before it starts */
    public static function latestYear(int $currentYear): int
    {
        return $currentYear + 1;
    }
}
