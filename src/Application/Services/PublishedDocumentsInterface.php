<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Application\DTOs\DownloadableDocumentDTO;
use Modules\Transparency\Application\DTOs\PortalDocumentGroupDTO;

/**
 * The archive as members read it: published documents only. Who may read is decided before asking
 * (EnsureAssociationMember); drafts never leave the panel.
 */
interface PublishedDocumentsInterface
{
    /**
     * Grouped by type in the association's order (DocumentTypesInterface), newest first: by date, or
     * by fiscal year (then date) the types that go by it. Those without published documents are left
     * out, and a document of an unknown type is among the other ones.
     *
     * @return list<PortalDocumentGroupDTO>
     */
    public function groups(): array;

    /**
     * The published document with that id; null when there is none, it is a draft or the id is
     * malformed, all alike.
     */
    public function find(string $id): ?DownloadableDocumentDTO;
}
