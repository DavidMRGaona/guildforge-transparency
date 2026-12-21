<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * Where a request for documentation stands: waiting for the board, answered (the board gave or
 * published what was asked) or refused. Only a pending request can be closed, once.
 */
enum RequestStatus: string
{
    case Pending = 'pending';
    case Granted = 'granted';
    case Rejected = 'rejected';

    public function isClosed(): bool
    {
        return $this !== self::Pending;
    }
}
