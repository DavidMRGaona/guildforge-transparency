<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain;

/**
 * The latest of some calendar days (`Y-m-d`, which sort as text), leaving out those unknown.
 */
final class LatestDay
{
    public static function of(?string ...$days): ?string
    {
        $known = array_filter($days, static fn (?string $day): bool => $day !== null);

        return $known === [] ? null : max($known);
    }
}
