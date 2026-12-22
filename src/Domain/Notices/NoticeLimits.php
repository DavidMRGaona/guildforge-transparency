<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Notices;

/**
 * When a notice whose job was lost is taken up again, and until when it is worth sending.
 */
final class NoticeLimits
{
    /** Minutes past its time a wait is left to its own job: longer than that job's retries */
    public const int OVERDUE_MINUTES = 10;

    /** Minutes without progress after which a delivery is queued again: longer than its job's own retries */
    public const int STALLED_MINUTES = 15;

    /**
     * Hours after which a notice is given up. One about an assembly that has not started yet is
     * told however late; its delivery, once started, keeps to this limit too. Also how long a notice
     * of publications taken back is recent enough to tell again what it named.
     */
    public const int GIVE_UP_HOURS = 48;
}
