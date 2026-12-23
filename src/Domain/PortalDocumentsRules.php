<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain;

/**
 * How many documents the portal shows and where: all of them while they are few, and otherwise the
 * latest ones with the way to their own page.
 */
final class PortalDocumentsRules
{
    /** Up to these, the block of the portal lists every one */
    public const int ALL_IN_PORTAL = 10;

    public const int LATEST = 5;

    public const int PER_PAGE = 20;

    /** Characters (code points) of a search that count */
    public const int SEARCH_MAX_LENGTH = 100;

    /** Whether the block of the portal lists them all, and not just the most recent */
    public static function portalShowsAll(int $published): bool
    {
        return $published <= self::ALL_IN_PORTAL;
    }
}
