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
     * Grouped by kind in the order of DocumentType, newest first: minutes, notices and other
     * documents by date, accounts, budgets and activity reports by fiscal year (then date). Kinds
     * without published documents are left out.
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
