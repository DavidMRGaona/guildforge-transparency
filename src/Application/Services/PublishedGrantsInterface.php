<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Application\DTOs\PortalGrantYearDTO;

interface PublishedGrantsInterface
{
    /**
     * The grants grouped by year, the latest year first, each with its totals. Empty without any.
     *
     * @return list<PortalGrantYearDTO>
     */
    public function years(): array;
}
