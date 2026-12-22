<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\GrantResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Transparency\Filament\Resources\GrantResource;

final class EditGrant extends EditRecord
{
    use HasKnowledgeGuideAction;

    protected static string $resource = GrantResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([GrantResource::deleteAction(DeleteAction::make()), $this->knowledgeGuideAction('transparency.panel.grants')]);
    }
}
