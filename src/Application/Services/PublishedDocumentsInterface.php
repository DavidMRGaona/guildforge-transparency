<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Application\DTOs\DocumentPageDTO;
use Modules\Transparency\Application\DTOs\DocumentSearchDTO;
use Modules\Transparency\Application\DTOs\DownloadableDocumentDTO;
use Modules\Transparency\Application\DTOs\PortalDocumentsDTO;

/**
 * The archive as members read it: published documents only. Who may read is decided before asking
 * (EnsureAssociationMember); drafts never leave the panel.
 */
interface PublishedDocumentsInterface
{
    /**
     * For the portal: every one while they are few (PortalDocumentsRules), grouped by type in the
     * association's order (DocumentTypesInterface) and newest first, by date or by fiscal year (then
     * date) the types that go by it. Types without published documents are left out, and a document
     * of an unknown type is among the other ones. When they are many, their summary.
     */
    public function overview(): PortalDocumentsDTO;

    /**
     * A page of those that match: every word of the text in the title or the description, whatever
     * the capitals and the accents, the type and the year, which is the fiscal one for the types that
     * go by it and the one of the date for the rest. Newest first within each year.
     */
    public function search(DocumentSearchDTO $search): DocumentPageDTO;

    /**
     * How the page of the documents shows these: by their type, by the year too when they share it,
     * and the page they are on when it is the same one (spread over several, the first). Null when the portal does as well: it lists every document, they are of several types or
     * none of them is published now.
     *
     * @param  list<string>  $ids
     */
    public function searchFor(array $ids): ?DocumentSearchDTO;

    /**
     * The published document with that id; null when there is none, it is a draft or the id is
     * malformed, all alike.
     */
    public function find(string $id): ?DownloadableDocumentDTO;
}
