<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Application\DTOs\PublishedItemDTO;
use Modules\Transparency\Domain\Notices\Publication;

/**
 * What members can read now of a list of publications, asked before telling them and again when each
 * notice is delivered.
 */
interface PublishedItemsInterface
{
    /**
     * Those still published, and not in a block the board hides, in the order given.
     *
     * @param  list<Publication>  $publications
     * @return list<PublishedItemDTO>
     */
    public function stillReadable(array $publications): array;
}
