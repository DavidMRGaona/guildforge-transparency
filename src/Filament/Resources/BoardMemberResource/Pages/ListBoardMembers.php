<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\BoardMemberResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Transparency\Filament\Resources\BoardMemberResource;

final class ListBoardMembers extends ListRecords
{
    protected static string $resource = BoardMemberResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
