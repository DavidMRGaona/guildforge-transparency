<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\DocumentRequestResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Modules\Transparency\Filament\Resources\DocumentRequestResource;

final class ListDocumentRequests extends ListRecords
{
    use HasKnowledgeGuideAction;

    protected static string $resource = DocumentRequestResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([$this->knowledgeGuideAction('transparency.panel.requests')]);
    }
}
