<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\BoardMemberResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Transparency\Filament\Resources\BoardMemberResource;

final class EditBoardMember extends EditRecord
{
    protected static string $resource = BoardMemberResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [BoardMemberResource::deleteAction(DeleteAction::make())];
    }
}
