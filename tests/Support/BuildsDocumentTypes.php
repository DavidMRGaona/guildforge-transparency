<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use Modules\Transparency\Application\DTOs\DocumentTypeDataDTO;
use Modules\Transparency\Application\DTOs\DocumentTypeDTO;
use Modules\Transparency\Application\Services\DocumentTypeServiceInterface;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Domain\Enums\DocumentType;

/**
 * Types of document: the platform's as they come, without the application, and the association's own.
 */
trait BuildsDocumentTypes
{
    protected static function platformType(DocumentType $type): DocumentTypeDTO
    {
        return new DocumentTypeDTO($type->value, $type->value, $type->value, $type->requiresFiscalYear(), true, $type);
    }

    /** @return string its key */
    protected function ownType(string $name = 'Acta de reunión', string $groupName = 'Actas de reuniones', bool $byFiscalYear = false, ?string $description = null): string
    {
        return app(DocumentTypeServiceInterface::class)->create(DocumentTypeDataDTO::fromInput($name, $groupName, $byFiscalYear, $description));
    }

    protected function typeOf(string $key): DocumentTypeDTO
    {
        $type = app(DocumentTypesInterface::class)->find($key);
        self::assertInstanceOf(DocumentTypeDTO::class, $type);

        return $type;
    }
}
