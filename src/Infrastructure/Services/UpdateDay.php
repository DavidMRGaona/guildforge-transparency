<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\Services\TimezoneServiceInterface;
use DateTimeInterface;
use Modules\Transparency\Domain\LatestDay;

/**
 * The calendar day (`Y-m-d`) of a change, in the display zone: what «Actualizado el …» shows.
 */
final readonly class UpdateDay
{
    public function __construct(private TimezoneServiceInterface $timezone) {}

    /**
     * The day of the latest of the given instants; null when there is none.
     */
    public function of(?DateTimeInterface ...$instants): ?string
    {
        return LatestDay::of(...array_map(
            fn (?DateTimeInterface $instant): ?string => $instant instanceof DateTimeInterface ? $this->timezone->toDisplay($instant)->format('Y-m-d') : null,
            array_values($instants),
        ));
    }
}
