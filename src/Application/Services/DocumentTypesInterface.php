<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Application\DTOs\DocumentTypeDTO;

/**
 * The types of document there are, the platform's and the association's own, in the association's
 * order: the one of the portal, of the forms and of the filters. Read once per request.
 */
interface DocumentTypesInterface
{
    /**
     * @return list<DocumentTypeDTO> every one, those no longer used included
     */
    public function all(): array;

    /**
     * Those a document may be given, and the one it already has even if it is no longer used.
     *
     * @return list<DocumentTypeDTO>
     */
    public function offered(?string $current = null): array;

    /** The type with that key; null when there is none */
    public function find(string $key): ?DocumentTypeDTO;

    /**
     * The type a document is shown under: «Otro documento» for a key nobody knows, which is logged
     * and never an error.
     */
    public function of(string $key): DocumentTypeDTO;

    /** Read them again: they have changed */
    public function reload(): void;
}
