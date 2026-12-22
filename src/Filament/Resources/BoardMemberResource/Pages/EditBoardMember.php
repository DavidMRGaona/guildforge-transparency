<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\BoardMemberResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Transparency\Filament\Resources\BoardMemberResource;
use Modules\Transparency\Filament\Support\PendingNameErasure;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;

final class EditBoardMember extends EditRecord
{
    use HasKnowledgeGuideAction;

    protected static string $resource = BoardMemberResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([BoardMemberResource::deleteAction(DeleteAction::make()), $this->knowledgeGuideAction('transparency.panel.board')]);
    }

    /**
     * A name said to be another person's no longer waits to be erased. Asked of the stored entry
     * again: only one that was waiting, and only with a name that really changes.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $somebodyElses = (bool) ($data[PendingNameErasure::SOMEBODY_ELSES] ?? false);
        unset($data[PendingNameErasure::SOMEBODY_ELSES]);
        $name = $data['display_name'] ?? null;

        if ($somebodyElses && $record instanceof BoardMemberModel && PendingNameErasure::isStoredFor($record) && is_string($name) && $name !== $record->display_name) {
            $record->name_erasure_pending = false;
        }

        return parent::handleRecordUpdate($record, $data);
    }
}
