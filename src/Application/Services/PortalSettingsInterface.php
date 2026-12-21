<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Domain\ValueObjects\Introduction;

/**
 * The portal's settings, saved from «Sistema → Configuración → Transparencia» in the module's
 * settings row (`module_settings:transparency`) over the shipped defaults (config/settings.php).
 */
interface PortalSettingsInterface
{
    public function introduction(): Introduction;

    /**
     * Stores the text as Introduction keeps it; every other setting stays as it was.
     */
    public function saveIntroduction(?string $text): void;
}
