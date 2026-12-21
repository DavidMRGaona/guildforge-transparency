<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Application\DTOs\MembershipFiguresDTO;

/**
 * How many members the association has today and the fees in force, asked through the core's
 * contracts, never to another module nor to its tables.
 */
interface MembershipFiguresInterface
{
    /**
     * Each figure stands on its own: the one that cannot be told is left out. Null when neither can.
     */
    public function today(): ?MembershipFiguresDTO;
}
