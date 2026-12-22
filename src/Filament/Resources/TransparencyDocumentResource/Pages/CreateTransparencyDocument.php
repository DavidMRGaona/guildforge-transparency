<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages;

use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use App\Domain\PrivateFiles\Exceptions\PrivateFileUnavailableException;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Domain\Exceptions\DocumentRefusedException;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Filament\Support\DocumentFormData;
use Modules\Transparency\Filament\Support\SilentNotice;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;

final class CreateTransparencyDocument extends CreateRecord
{
    protected static string $resource = TransparencyDocumentResource::class;

    /**
     * Through the service, which hands the file to the core's private store; a refusal of the store
     * shows on the file field, with the store's words
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $file = DocumentFormData::uploadedPath($data['file'] ?? null);

        // The field is required: only a forged call gets here without a file
        if ($file === null) {
            throw ValidationException::withMessages(['data.file' => __('validation.required', ['attribute' => __('transparency::messages.documents.fields.file')])]);
        }

        try {
            $id = app(DocumentServiceInterface::class)->create(DocumentFormData::toDto($data), $file, SilentNotice::isTicked($this->data));
        } catch (PrivateFileRefusedException|PrivateFileUnavailableException $exception) {
            throw DocumentFormData::fileError($exception);
        } catch (DocumentRefusedException $exception) {
            throw DocumentFormData::refusalError($exception);
        }

        return TransparencyDocumentModel::query()->findOrFail($id);
    }
}
