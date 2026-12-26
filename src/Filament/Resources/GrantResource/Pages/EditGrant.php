<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\GrantResource\Pages;

use App\Application\Association\Grants\Enums\ReceivedGrantsOutcome;
use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Transparency\Application\Services\FollowedGrantsInterface;
use Modules\Transparency\Filament\Resources\GrantResource;
use Modules\Transparency\Filament\Support\TreasuryGrantActions;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;

final class EditGrant extends EditRecord
{
    use HasKnowledgeGuideAction;

    protected static string $resource = GrantResource::class;

    /**
     * What was received is the treasury's again: read now, and not left as somebody wrote it until the
     * next hour
     */
    protected function afterSave(): void
    {
        $grant = $this->getRecord();

        if (! $grant instanceof GrantModel || ! $grant->followsTreasury() || $grant->received_by_hand || ! $grant->wasChanged('received_by_hand')) {
            return;
        }

        if (app(FollowedGrantsInterface::class)->refresh()->outcome !== ReceivedGrantsOutcome::Read) {
            TreasuryGrantActions::sayUnread();
        }

        $grant->refresh();
        $this->refreshFormData(GrantModel::AMOUNTS);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([GrantResource::deleteAction(DeleteAction::make()), $this->knowledgeGuideAction('transparency.panel.grants')]);
    }
}
