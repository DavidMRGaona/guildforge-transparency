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

    /**
     * The same as anybody reads them while the board makes them public: without the resolutions,
     * which are the members', the day of the last change, which also moves with them, nor their ids.
     *
     * @return list<PortalGrantYearDTO>
     */
    public function publicYears(): array;
}
