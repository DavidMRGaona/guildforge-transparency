<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages;

use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use App\Domain\PrivateFiles\Exceptions\PrivateFileUnavailableException;
use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Domain\Enums\DocumentRefusal;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Exceptions\DocumentRefusedException;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Filament\Support\DocumentFormData;
use Modules\Transparency\Filament\Support\SilentNotice;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;

final class CreateTransparencyDocument extends CreateRecord
{
    use HasKnowledgeGuideAction;

    protected static string $resource = TransparencyDocumentResource::class;

    /** Values the form may open with, in the address: a kind of document and, for minutes, their assembly */
    private const string TYPE_PARAMETER = 'tipo';

    private const string ASSEMBLY_PARAMETER = 'asamblea';

    /** The form of new minutes of an assembly («Añadir acta») */
    public static function urlForMinutesOf(AssemblyModel $assembly): string
    {
        return self::getUrl([self::TYPE_PARAMETER => DocumentType::Minutes->value, self::ASSEMBLY_PARAMETER => $assembly->id]);
    }

    /**
     * Anybody can write an address: only a type in use is chosen, and only an assembly the
     * field itself offers. Saving checks both again.
     */
    protected function afterFill(): void
    {
        $type = request()->query(self::TYPE_PARAMETER);
        $type = is_string($type) ? app(DocumentTypesInterface::class)->find($type) : null;

        if ($type?->inUse !== true) {
            return;
        }

        $this->data['type'] = $type->key;
        $assembly = request()->query(self::ASSEMBLY_PARAMETER);

        if (! $type->is(DocumentType::Minutes) || $assembly === null) {
            return;
        }

        $assembly = is_string($assembly) ? Str::lower($assembly) : '';

        if (array_key_exists($assembly, TransparencyDocumentResource::assemblyOptions())) {
            $this->data['assembly_id'] = $assembly;

            return;
        }

        // Cancelled or deleted since the page with the link was opened
        Notification::make()->title(DocumentRefusal::AssemblyNotFound->message())->warning()->send();
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([$this->knowledgeGuideAction('transparency.panel.documents')]);
    }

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
