<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Exceptions;

use DomainException;

/**
 * No version of the rules with that id (or a malformed id).
 */
final class RuleVersionNotFoundException extends DomainException
{
    public function __construct()
    {
        parent::__construct('Rule version not found');
    }
}
