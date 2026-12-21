<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Rules;

/**
 * An article whose number does not follow the one before it (out of order or skipping some).
 */
final readonly class NumberingGap
{
    public function __construct(
        public string $label,
        public string $after,
    ) {}
}
