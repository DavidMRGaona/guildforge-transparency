<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Application\DTOs\AssociationFactsDTO;
use Modules\Transparency\Application\DTOs\LegalFactDTO;

/**
 * Who the association is: name, tax id, registry and address from the site's legal texts, the rest
 * from the portal's settings.
 */
interface AssociationFactsInterface
{
    /**
     * What members see; null when there is nothing to show.
     */
    public function forMembers(): ?AssociationFactsDTO;

    /**
     * The facts of the legal texts as they are written now, empty and example ones included.
     *
     * @return list<LegalFactDTO>
     */
    public function legalFacts(): array;
}
