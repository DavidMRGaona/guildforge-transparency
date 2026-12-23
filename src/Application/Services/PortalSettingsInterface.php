<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use DateTimeImmutable;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Domain\Enums\PortalAudience;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Exceptions\PortalSettingsChangedMeanwhileException;
use Modules\Transparency\Domain\Exceptions\PortalSettingsUnavailableException;
use Modules\Transparency\Domain\ValueObjects\AssociationDetails;
use Modules\Transparency\Domain\ValueObjects\Introduction;

/**
 * The portal's settings, saved from «Sistema → Configuración → Transparencia» in the module's
 * settings row (`module_settings:transparency`) over the shipped defaults (config/settings.php).
 */
interface PortalSettingsInterface
{
    /**
     * Who a block is for. Members only unless the settings clearly say another audience the block
     * admits: one that is missing or cannot be read is never public. Who reads what is asked to
     * PortalAccessInterface, never worked out from here.
     */
    public function audienceOf(PortalBlock $block): PortalAudience;

    /**
     * Whether search engines may list the public pages. Only after a clear yes, and it makes
     * nothing public by itself.
     */
    public function letsSearchEnginesIn(): bool;

    /**
     * Whether members see a block in the portal. Shown unless the settings clearly say no: one
     * that is missing or cannot be read counts as shown. Ask it before telling members about
     * something of a block, so nobody is sent to a block that is not there.
     */
    public function shows(PortalBlock $block): bool;

    /**
     * Whether members may propose items for the agenda. Only after a clear yes: a setting that is
     * missing or cannot be read takes none.
     */
    public function takesAgendaProposals(): bool;

    public function introduction(): Introduction;

    /** When the introduction's text last changed; null when it was never written */
    public function introductionChangedAt(): ?DateTimeImmutable;

    public function association(): AssociationDetails;

    /** When what is written here about the association last changed; null when it never was */
    public function associationChangedAt(): ?DateTimeImmutable;

    /**
     * What is stored now, read from the table: what a form opens with and hands back to save().
     *
     * @throws PortalSettingsUnavailableException when it cannot be read; never the defaults instead
     */
    public function current(): PortalSettingsDTO;

    /**
     * Saves only what differs from `$read`, what current() gave when the form was opened, so an
     * older form never undoes what somebody else saved meanwhile. Without `$read`, everything given
     * is saved over what is stored. Every other setting of the row stays as it was, and two saves
     * at once wait for each other.
     *
     * @return bool whether something changed
     *
     * @throws PortalSettingsChangedMeanwhileException when one of the settings being changed is no longer as it was read; nothing is saved
     * @throws PortalSettingsUnavailableException when the row cannot be read first; nothing is saved
     */
    public function save(PortalSettingsDTO $settings, ?PortalSettingsDTO $read = null): bool;
}
