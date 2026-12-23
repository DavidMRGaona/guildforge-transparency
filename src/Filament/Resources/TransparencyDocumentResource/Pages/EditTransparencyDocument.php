<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages;

use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use App\Domain\PrivateFiles\Exceptions\PrivateFileUnavailableException;
use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Exceptions\DocumentNotFoundException;
use Modules\Transparency\Domain\Exceptions\DocumentRefusedException;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Filament\Support\DocumentFormData;
use Modules\Transparency\Filament\Support\SilentNotice;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;

final class EditTransparencyDocument extends EditRecord
{
    use HasKnowledgeGuideAction;

    protected static string $resource = TransparencyDocumentResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([
            TransparencyDocumentResource::downloadAction(),
            // They refresh the record, so the file and the type lock or unlock in the form at once
            TransparencyDocumentResource::approveAction(),
            TransparencyDocumentResource::withdrawApprovalAction(),
            TransparencyDocumentResource::deleteAction(DeleteAction::make()),
            $this->knowledgeGuideAction($this->isMinutes() ? 'transparency.panel.minutes' : 'transparency.panel.documents'),
        ]);
    }

    /**
     * A document of a type that does not exist is shown among the other ones, and saving it puts it
     * there.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (is_string($data['type'] ?? null)) {
            $data['type'] = app(DocumentTypesInterface::class)->of($data['type'])->key;
        }

        return $data;
    }

    /** Minutes have a guide of their own, on their approval */
    private function isMinutes(): bool
    {
        $record = $this->getRecord();

        return $record instanceof TransparencyDocumentModel && $record->type === DocumentType::Minutes->value;
    }

    /**
     * Through the service: a new file replaces the current one, which is let go of; without one the
     * current file stays
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // Approved minutes show their type locked, and a locked field sends nothing: they stay minutes
        if ($record instanceof TransparencyDocumentModel && ! isset($data['type'])) {
            $data['type'] = $record->type;
        }

        try {
            app(DocumentServiceInterface::class)->update(
                (string) $record->getKey(),
                DocumentFormData::toDto($data),
                DocumentFormData::uploadedPath($data['file'] ?? null),
                SilentNotice::isTicked($this->data),
            );
        } catch (PrivateFileRefusedException|PrivateFileUnavailableException $exception) {
            throw DocumentFormData::fileError($exception);
        } catch (DocumentRefusedException $exception) {
            throw DocumentFormData::refusalError($exception);
        } catch (DocumentNotFoundException) {
            throw ValidationException::withMessages(['data.title' => __('transparency::messages.documents.validation.gone')]);
        }

        return $record->refresh();
    }

    /**
     * The upload is done with: the form shows the file the archive keeps now
     */
    protected function afterSave(): void
    {
        $this->fillForm();
    }
}
