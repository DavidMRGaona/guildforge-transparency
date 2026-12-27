<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * What whoever keeps the portal says of a grant that follows the treasury, once they have read it:
 * the treasury's own words may name people and are never published by themselves
 */
final readonly class GrantTextsDTO
{
    public function __construct(
        public string $grantor,
        public string $purpose,
        public int $year,
    ) {}
}
