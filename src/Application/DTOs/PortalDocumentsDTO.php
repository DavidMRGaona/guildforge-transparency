<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * The published documents in the portal: every one by its type while they are few, or their summary.
 */
final readonly class PortalDocumentsDTO
{
    /**
     * @param  list<PortalDocumentGroupDTO>  $groups  empty with a summary, or with none published
     */
    public function __construct(
        public array $groups,
        public ?PortalDocumentsSummaryDTO $summary,
        /** Display-zone day of the last change to any published document, shown or not, `Y-m-d` */
        public ?string $updatedOn,
    ) {}
}
