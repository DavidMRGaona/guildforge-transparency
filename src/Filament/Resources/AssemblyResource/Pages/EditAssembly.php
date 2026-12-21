<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\AssemblyResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Transparency\Filament\Resources\AssemblyResource;

final class EditAssembly extends EditRecord
{
    protected static string $resource = AssemblyResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            AssemblyResource::cancelAction()->after(function (): void {
                $this->refreshFormData(['status']);
            }),
            AssemblyResource::deleteAction(DeleteAction::make()),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return AssemblyResource::normalise($data);
    }
}
