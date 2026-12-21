<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\AssemblyResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Transparency\Filament\Resources\AssemblyResource;

final class CreateAssembly extends CreateRecord
{
    protected static string $resource = AssemblyResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return AssemblyResource::normalise($data);
    }
}
