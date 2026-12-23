<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Transparency\Filament\Resources\DocumentTypeResource;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;

final class ListTransparencyDocuments extends ListRecords
{
    use HasKnowledgeGuideAction;

    protected static string $resource = TransparencyDocumentResource::class;

    public const string TYPES_ACTION = 'documentTypes';

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([CreateAction::make(), $this->typesAction(), $this->knowledgeGuideAction('transparency.panel.documents')]);
    }

    /** The types are in another group of the menu */
    private function typesAction(): Action
    {
        return Action::make(self::TYPES_ACTION)
            ->label(DocumentTypeResource::getTitleCasePluralModelLabel())
            ->icon('heroicon-o-tag')
            ->color('gray')
            ->url(static fn (): string => DocumentTypeResource::getUrl('index'))
            ->visible(static fn (): bool => DocumentTypeResource::canAccess());
    }
}
