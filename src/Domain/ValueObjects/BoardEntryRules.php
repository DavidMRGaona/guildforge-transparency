<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\ValueObjects;

/**
 * What a board entry may hold: short plain texts, with no control characters and never blank.
 */
final class BoardEntryRules
{
    public const int POSITION_MAX = 80;

    public const int NAME_MAX = 120;
}
