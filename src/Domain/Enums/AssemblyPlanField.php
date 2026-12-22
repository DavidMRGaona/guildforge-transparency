<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * What of an assembly, when it changes, is told to the members. The case order is the order a
 * notice lists them in.
 */
enum AssemblyPlanField: string
{
    case HeldAt = 'held_at';
    case SecondCallAt = 'second_call_at';
    case Place = 'place';
    case OnlineUrl = 'online_url';
}
