<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Exceptions;

use DomainException;
use Modules\Transparency\Domain\Enums\GrantFollowRefusal;

/**
 * A grant of the portal that cannot follow one of the treasury: nothing was changed.
 */
final class GrantFollowRefusedException extends DomainException
{
    public function __construct(public readonly GrantFollowRefusal $reason)
    {
        parent::__construct('Following a grant of the treasury refused: '.$reason->value);
    }

    public function userMessage(): string
    {
        return $this->reason->message();
    }
}
