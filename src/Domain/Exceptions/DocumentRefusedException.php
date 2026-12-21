<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Exceptions;

use DomainException;
use Modules\Transparency\Domain\Enums\DocumentRefusal;

/**
 * A change to a document that cannot be made: nothing was changed.
 */
final class DocumentRefusedException extends DomainException
{
    public function __construct(public readonly DocumentRefusal $reason)
    {
        parent::__construct('Document change refused: '.$reason->value);
    }
}
