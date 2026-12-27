<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Search;

use App\Domain\Search\Enums\SearchAudience;
use Modules\Transparency\Application\Services\PortalAccessInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\PortalReader;

/**
 * Who the search documents of a block are stored for, asked to the one place that decides who reads
 * it. What is stored only narrows the search: each source checks its hits again for whoever searches.
 */
final readonly class BlockSearchAudience
{
    public function __construct(private PortalAccessInterface $access) {}

    /** Null when nobody reads it: with the block hidden there is nothing to store */
    public function of(PortalBlock $block): ?SearchAudience
    {
        return match (true) {
            $this->access->reads(PortalReader::Visitor, $block) => SearchAudience::Public,
            $this->access->reads(PortalReader::Member, $block) => SearchAudience::Members,
            default => null,
        };
    }
}
