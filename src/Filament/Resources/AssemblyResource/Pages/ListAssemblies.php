<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\AssemblyResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Transparency\Filament\Resources\AssemblyResource;

final class ListAssemblies extends ListRecords
{
    protected static string $resource = AssemblyResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
