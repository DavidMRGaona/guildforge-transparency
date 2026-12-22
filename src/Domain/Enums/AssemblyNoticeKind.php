<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * What a notice about an assembly tells the members.
 */
enum AssemblyNoticeKind: string
{
    /** Called for the first time, or called again after being cancelled */
    case Called = 'called';
    /** Another date, time, place or link to attend online */
    case Changed = 'changed';
    /** Cancelled, or deleted once members knew of it */
    case Cancelled = 'cancelled';
}
