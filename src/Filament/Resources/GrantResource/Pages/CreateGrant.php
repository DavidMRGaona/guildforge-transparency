<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\GrantResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Modules\Transparency\Filament\Resources\GrantResource;

final class CreateGrant extends CreateRecord
{
    use HasKnowledgeGuideAction;

    protected static string $resource = GrantResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([$this->knowledgeGuideAction('transparency.panel.grants')]);
    }
}
