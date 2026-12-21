<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Exceptions;

use DomainException;
use Modules\Transparency\Domain\Enums\RuleTextRefusal;

/**
 * A pasted text that cannot be kept as a version of the rules: nothing is saved.
 */
final class RuleTextNotRecognisedException extends DomainException
{
    public function __construct(public readonly RuleTextRefusal $reason)
    {
        parent::__construct('Rule text not recognised: '.$reason->value);
    }
}
