<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\GrantResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Transparency\Filament\Resources\GrantResource;

final class EditGrant extends EditRecord
{
    protected static string $resource = GrantResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [GrantResource::deleteAction(DeleteAction::make())];
    }
}
