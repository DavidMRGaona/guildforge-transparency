<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Exceptions;

use DomainException;
use Modules\Transparency\Domain\Enums\DocumentTypeRefusal;

/**
 * A change to the types of document that cannot be made: nothing was changed.
 */
final class DocumentTypeRefusedException extends DomainException
{
    /**
     * @param  int  $documents  how many documents the type has, when they are the reason
     */
    public function __construct(
        public readonly DocumentTypeRefusal $reason,
        public readonly int $documents = 0,
    ) {
        parent::__construct('Change to the types of document refused: '.$reason->value);
    }

    public function userMessage(): string
    {
        return $this->reason->message($this->documents);
    }
}
