<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages;

use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use App\Domain\PrivateFiles\Exceptions\PrivateFileUnavailableException;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Domain\Exceptions\DocumentNotFoundException;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Filament\Support\DocumentFormData;

final class EditTransparencyDocument extends EditRecord
{
    protected static string $resource = TransparencyDocumentResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            TransparencyDocumentResource::downloadAction(),
            TransparencyDocumentResource::deleteAction(DeleteAction::make()),
        ];
    }

    /**
     * Through the service: a new file replaces the current one, which is let go of; without one the
     * current file stays
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            app(DocumentServiceInterface::class)->update(
                (string) $record->getKey(),
                DocumentFormData::toDto($data),
                DocumentFormData::uploadedPath($data['file'] ?? null),
            );
        } catch (PrivateFileRefusedException|PrivateFileUnavailableException $exception) {
            throw DocumentFormData::fileError($exception);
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
