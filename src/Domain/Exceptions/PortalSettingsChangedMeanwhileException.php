<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Exceptions;

use RuntimeException;

/**
 * Somebody else changed the very settings being saved since they were read. Nothing was saved.
 */
final class PortalSettingsChangedMeanwhileException extends RuntimeException
{
    /**
     * @param  list<string>  $keys  the settings changed meanwhile, as the module's settings name them
     */
    public function __construct(public readonly array $keys)
    {
        parent::__construct('Settings of the portal changed since they were read: '.implode(', ', $keys).'.');
    }
}
