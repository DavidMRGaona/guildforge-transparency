<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\GrantResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Transparency\Filament\Resources\GrantResource;

final class ListGrants extends ListRecords
{
    protected static string $resource = GrantResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
