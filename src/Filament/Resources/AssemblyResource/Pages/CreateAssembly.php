<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\AssemblyResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Transparency\Filament\Resources\AssemblyResource;
use Modules\Transparency\Filament\Support\SilentNotice;

final class CreateAssembly extends CreateRecord
{
    use HasKnowledgeGuideAction;

    protected static string $resource = AssemblyResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([$this->knowledgeGuideAction('transparency.panel.assemblies')]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return AssemblyResource::normalise($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return AssemblyResource::saving(SilentNotice::isTicked($this->data), fn (): Model => parent::handleRecordCreation($data));
    }
}
