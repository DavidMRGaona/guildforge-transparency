<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\DocumentTypeResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Modules\Transparency\Application\Services\DocumentTypeServiceInterface;
use Modules\Transparency\Domain\Exceptions\DocumentTypeRefusedException;
use Modules\Transparency\Filament\Resources\DocumentTypeResource;

final class ListDocumentTypes extends ListRecords
{
    use HasKnowledgeGuideAction;

    protected static string $resource = DocumentTypeResource::class;

    public function getSubheading(): string
    {
        return (string) __('transparency::messages.document_types.subheading');
    }

    /**
     * Through the service: most of the platform's types have no row for Filament to number.
     *
     * @param  array<int|string>  $order
     */
    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        if (! $this->getTable()->isReorderable()) {
            return;
        }

        try {
            app(DocumentTypeServiceInterface::class)->reorder(array_values(array_map(strval(...), $order)));
        } catch (DocumentTypeRefusedException $exception) {
            Notification::make()->title($exception->userMessage())->danger()->send();
        }

        $this->flushCachedTableRecords();
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([DocumentTypeResource::createAction(), $this->knowledgeGuideAction('transparency.panel.document-types')]);
    }
}
