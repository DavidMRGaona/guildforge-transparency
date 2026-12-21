<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use DateTimeImmutable;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\ValueObjects\AssociationDetails;
use Modules\Transparency\Domain\ValueObjects\Introduction;

/**
 * The portal's settings, saved from «Sistema → Configuración → Transparencia» in the module's
 * settings row (`module_settings:transparency`) over the shipped defaults (config/settings.php).
 */
interface PortalSettingsInterface
{
    /**
     * Whether the board shows a block in the portal. Shown unless the settings clearly say no: one
     * that is missing or cannot be read counts as shown. Ask it before telling members about
     * something of a block, so nobody is sent to a block that is not there.
     */
    public function shows(PortalBlock $block): bool;

    public function introduction(): Introduction;

    /** When the introduction's text last changed; null when it was never written */
    public function introductionChangedAt(): ?DateTimeImmutable;

    public function association(): AssociationDetails;

    /** When what is written here about the association last changed; null when it never was */
    public function associationChangedAt(): ?DateTimeImmutable;

    /**
     * Stores the whole form, texts as their value objects keep them; every other setting of the row
     * stays as it was. Nothing is written when the row cannot be read first.
     */
    public function save(PortalSettingsDTO $settings): void;
}
