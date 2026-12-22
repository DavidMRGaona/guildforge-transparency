<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Support;

use App\Application\Services\TimezoneServiceInterface;
use DateTimeInterface;

/**
 * The second call of an assembly as it is written beside the first one, in the display zone: only
 * its time when they are on the same day («19:30»), its whole date otherwise («02/03/2027 19:00»).
 */
final readonly class SecondCallText
{
    public function __construct(private TimezoneServiceInterface $timezone) {}

    /**
     * @param  DateTimeInterface  ...$beside  what is read next to it: the first call and, when it
     *                                        changed, the ones there were before
     */
    public function write(DateTimeInterface $secondCall, DateTimeInterface ...$beside): string
    {
        foreach ($beside as $instant) {
            if ($this->day($instant) !== $this->day($secondCall)) {
                return $this->timezone->format($secondCall);
            }
        }

        return $this->timezone->format($secondCall, 'H:i');
    }

    private function day(DateTimeInterface $instant): string
    {
        return $this->timezone->format($instant, 'Y-m-d');
    }
}
