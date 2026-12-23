<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\PortalReader;

/**
 * The one place that decides who reads each part of the portal: its page, the pages of the rules
 * and the search ask here, on every request. It fails closed: whoever cannot be told to be a member
 * is not one, and a setting that cannot be read is never public.
 */
interface PortalAccessInterface
{
    /** Who somebody is to the portal; never throws */
    public function readerOf(?object $user): PortalReader;

    public function reads(PortalReader $reader, PortalBlock $block): bool;

    /**
     * Whether somebody reads any of the blocks; any part of the portal without naming one.
     */
    public function readsAny(PortalReader $reader, PortalBlock ...$blocks): bool;
}
