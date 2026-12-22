<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * The notices members get, as a delivery keeps them.
 */
enum MemberNoticeKind: string
{
    case Publications = 'publications';
    case Assembly = 'assembly';
}
