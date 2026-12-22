<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Exceptions;

use RuntimeException;

/**
 * The stored settings of the portal could not be read, so nothing may be written over them. It
 * carries no cause: a database error names the query and its values.
 */
final class PortalSettingsUnavailableException extends RuntimeException
{
    public static function unreadable(): self
    {
        return new self('The stored settings of the portal could not be read.');
    }
}
