<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use InvalidArgumentException;
use Modules\Transparency\Domain\DocumentTypeRules;
use Modules\Transparency\Domain\ValueObjects\OneLineText;

/**
 * A type of document as written in the panel, its names cleaned as any other line of the archive.
 */
final readonly class DocumentTypeDataDTO
{
    private function __construct(
        public string $name,
        public string $groupName,
        public bool $byFiscalYear,
    ) {}

    /**
     * @throws InvalidArgumentException a name with nothing to see
     */
    public static function fromInput(?string $name, ?string $groupName, bool $byFiscalYear): self
    {
        $name = OneLineText::clean(DocumentTypeRules::composed($name ?? ''), DocumentTypeRules::NAME_MAX_LENGTH);
        $groupName = OneLineText::clean(DocumentTypeRules::composed($groupName ?? ''), DocumentTypeRules::NAME_MAX_LENGTH);

        if ($name === '' || $groupName === '') {
            throw new InvalidArgumentException('A type of document needs both its names.');
        }

        return new self($name, $groupName, $byFiscalYear);
    }
}
