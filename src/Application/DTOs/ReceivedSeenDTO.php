<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * What was received of a grant as somebody saw it when they chose the one of the treasury it follows, in
 * cents: what was written here and what the treasury said, null when it was not shown. Nobody agreed to
 * lose what is written to less than that.
 */
final readonly class ReceivedSeenDTO
{
    public function __construct(
        public ?int $here,
        public ?int $treasury,
    ) {}
}
