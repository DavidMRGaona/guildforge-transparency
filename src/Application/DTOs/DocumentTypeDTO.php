<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use Modules\Transparency\Domain\Enums\DocumentType;

/**
 * A type of document as it is now, one of the platform's or one of the association's.
 */
final readonly class DocumentTypeDTO
{
    public function __construct(
        /** What is stored with each document; it never changes */
        public string $key,
        /** Singular, for the panel and the notices */
        public string $name,
        /** The heading of its group in the portal */
        public string $groupName,
        /** Whether its documents belong to a fiscal year, and are sorted by it */
        public bool $byFiscalYear,
        /** Whether it is offered for new documents */
        public bool $inUse,
        /** Which of the platform's it is; null for the association's own */
        public ?DocumentType $platform = null,
        /** One of the platform's under another name */
        public bool $renamed = false,
    ) {}

    public function is(DocumentType $type): bool
    {
        return $this->platform === $type;
    }
}
