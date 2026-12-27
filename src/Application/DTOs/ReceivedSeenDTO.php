<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * What was received of a grant when somebody chose the one of the treasury it follows, in cents: what
 * was written here and what the treasury said. Whatever else there is by then, nobody agreed to it.
 */
final readonly class ReceivedSeenDTO
{
    public function __construct(
        public ?int $here,
        public ?int $treasury,
    ) {}
}
