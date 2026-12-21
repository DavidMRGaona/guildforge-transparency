<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Exceptions;

use DomainException;
use Modules\Transparency\Domain\Enums\RuleVersionRefusal;

/**
 * A change to a version of the rules that cannot be made: nothing was changed.
 */
final class RuleVersionRefusedException extends DomainException
{
    public function __construct(public readonly RuleVersionRefusal $reason)
    {
        parent::__construct('Rule version change refused: '.$reason->value);
    }
}
