<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Support;

use App\Application\Services\TimezoneServiceInterface;
use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use App\Domain\PrivateFiles\Exceptions\PrivateFileUnavailableException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Modules\Transparency\Application\DTOs\DocumentDataDTO;
use Modules\Transparency\Application\DTOs\DocumentTypeDTO;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Domain\Enums\DocumentRefusal;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Exceptions\DocumentRefusedException;

/**
 * Between the panel's form and the document service: the form's state as the service takes it, and
 * the store's refusals as errors on the fields, with the store's own words.
 */
final class DocumentFormData
{
    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when a value slips past the form's rules (a forged call)
     */
    public static function toDto(array $data): DocumentDataDTO
    {
        $type = app(DocumentTypesInterface::class)->find(self::text($data, 'type'));
        $status = DocumentStatus::tryFrom(self::text($data, 'status'));

        if (! $type instanceof DocumentTypeDTO) {
            throw ValidationException::withMessages(['data.type' => __('validation.in', ['attribute' => __('transparency::messages.documents.fields.type')])]);
        }

        if (! $status instanceof DocumentStatus) {
            throw ValidationException::withMessages(['data.status' => __('validation.in', ['attribute' => __('transparency::messages.documents.fields.status')])]);
        }

        $year = $data['fiscal_year'] ?? null;

        try {
            return DocumentDataDTO::fromInput(
                title: self::text($data, 'title'),
                type: $type,
                documentDate: self::text($data, 'document_date'),
                fiscalYear: is_numeric($year) ? (int) $year : null,
                description: self::text($data, 'description'),
                status: $status,
                currentYear: (int) app(TimezoneServiceInterface::class)->today()->format('Y'),
                assemblyId: self::text($data, 'assembly_id') !== '' ? self::text($data, 'assembly_id') : null,
            );
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['data.title' => __('transparency::messages.documents.validation.invalid')]);
        }
    }

    /**
     * The local path of the uploaded file, kept as a temporary file and never on a public disk
     */
    public static function uploadedPath(mixed $state): ?string
    {
        if (is_array($state)) {
            $state = array_first($state);
        }

        if (! $state instanceof TemporaryUploadedFile) {
            return null;
        }

        $path = $state->getRealPath();

        return $path !== '' ? $path : null;
    }

    /**
     * The error on the file field: what the store says, translated
     */
    public static function fileError(PrivateFileRefusedException|PrivateFileUnavailableException $exception): ValidationException
    {
        $message = $exception instanceof PrivateFileRefusedException
            ? $exception->userMessage()
            : (string) __('validation.private_file_unavailable');

        return ValidationException::withMessages(['data.file' => $message]);
    }

    /**
     * A refusal of the service, on the field it is about
     */
    public static function refusalError(DocumentRefusedException $exception): ValidationException
    {
        $field = match ($exception->reason) {
            DocumentRefusal::ApprovedFileLocked => 'data.file',
            DocumentRefusal::ApprovedTypeLocked, DocumentRefusal::TypeGone, DocumentRefusal::TypeNotInUse, DocumentRefusal::TypeChangedMeanwhile => 'data.type',
            DocumentRefusal::AssemblyNotFound => 'data.assembly_id',
            default => 'data.title',
        };

        return ValidationException::withMessages([$field => $exception->reason->message()]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function text(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return is_string($value) ? $value : '';
    }
}
