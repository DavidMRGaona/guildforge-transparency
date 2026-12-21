<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Exceptions;

use RuntimeException;

/**
 * No document has that id (or it was deleted meanwhile).
 */
final class DocumentNotFoundException extends RuntimeException
{
    public static function withId(string $id): self
    {
        return new self('No transparency document with id '.$id);
    }
}
