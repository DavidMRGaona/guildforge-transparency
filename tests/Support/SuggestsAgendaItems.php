<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\AgendaProposalServiceInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;

/**
 * Proposals for the agenda, sent through the module's service, and the switch that lets members send them.
 */
trait SuggestsAgendaItems
{
    protected function takeProposals(bool $taken = true, PortalBlock ...$hidden): void
    {
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(hidden: array_values($hidden), takesAgendaProposals: $taken));
    }

    protected function proposal(UserModel $member, string $point = 'Comprar mesas nuevas', string $reason = 'Las de ahora cojean.'): AgendaProposalModel
    {
        return AgendaProposalModel::query()->findOrFail(
            app(AgendaProposalServiceInterface::class)->submit($member->id, $point, $reason)->id,
        );
    }
}
