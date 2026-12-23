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
        /** What the association says one of its own is for, for the panel alone */
        public ?string $description = null,
    ) {}

    public function is(DocumentType $type): bool
    {
        return $this->platform === $type;
    }

    /**
     * What the panel says under its name: what one of the platform's does or, of an own one, what it
     * is for and that it goes by fiscal year. Never for the members.
     */
    public function about(): ?string
    {
        if ($this->platform instanceof DocumentType) {
            return $this->platform->behaviour();
        }

        if (! $this->byFiscalYear) {
            return $this->description;
        }

        $byFiscalYear = (string) __('transparency::messages.document_types.behaviours.own_by_fiscal_year');

        if ($this->description === null) {
            return $byFiscalYear;
        }

        // Written with a full stop or without it, the next sentence starts apart
        return $this->description.(preg_match('/[.!?…]$/u', $this->description) === 1 ? '' : '.').' '.$byFiscalYear;
    }
}
