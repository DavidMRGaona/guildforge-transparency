<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * What was received of a grant that follows the treasury, said by whoever keeps the portal: the books
 * do not know what came in before they were opened. Without an amount the portal says nothing of it.
 */
final readonly class ReceivedByHandDTO
{
    public function __construct(public ?int $cents) {}
}
