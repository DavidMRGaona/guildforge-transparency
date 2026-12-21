<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\PrivateFiles\DTOs\StoredPrivateFileDTO;
use App\Application\PrivateFiles\Services\PrivateFileStoreInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Transparency\Application\DTOs\DocumentDataDTO;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Domain\DocumentRules;
use Modules\Transparency\Domain\Exceptions\DocumentNotFoundException;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Throwable;

final readonly class DocumentService implements DocumentServiceInterface
{
    public function __construct(
        private PrivateFileStoreInterface $store,
    ) {}

    public function create(DocumentDataDTO $data, string $localFile): string
    {
        $stored = $this->storeFile($localFile);

        try {
            $document = TransparencyDocumentModel::query()->create([...$this->attributes($data), ...$this->fileAttributes($stored)]);
        } catch (Throwable $exception) {
            $this->releaseOrphan($stored);

            throw $exception;
        }

        return $document->id;
    }

    public function update(string $id, DocumentDataDTO $data, ?string $localFile = null): void
    {
        // Before storing anything: a document deleted meanwhile must not leave a file behind
        $this->find($id);
        $stored = $localFile !== null ? $this->storeFile($localFile) : null;

        try {
            DB::transaction(function () use ($id, $data, $stored): void {
                $document = $this->find($id, lock: true);
                $previous = $document->file_path;
                $document->fill($this->attributes($data));

                if ($stored instanceof StoredPrivateFileDTO) {
                    $document->fill($this->fileAttributes($stored));
                }

                $document->save();

                if ($stored instanceof StoredPrivateFileDTO && $previous !== $stored->path) {
                    $this->store->release($previous);
                }
            });
        } catch (Throwable $exception) {
            if ($stored instanceof StoredPrivateFileDTO) {
                $this->releaseOrphan($stored);
            }

            throw $exception;
        }
    }

    public function delete(string $id): void
    {
        DB::transaction(function () use ($id): void {
            $document = $this->find($id, lock: true);
            $path = $document->file_path;
            $document->delete();
            $this->store->release($path);
        });
    }

    private function storeFile(string $localFile): StoredPrivateFileDTO
    {
        return $this->store->store($localFile, DocumentRules::FOLDER, DocumentRules::acceptedKinds(), DocumentRules::MAX_BYTES);
    }

    private function find(string $id, bool $lock = false): TransparencyDocumentModel
    {
        // PostgreSQL refuses a malformed uuid instead of finding nothing
        if (! Str::isUuid($id)) {
            throw DocumentNotFoundException::withId($id);
        }

        $query = TransparencyDocumentModel::query()->whereKey(strtolower($id));

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first() ?? throw DocumentNotFoundException::withId($id);
    }

    /**
     * A file stored for a save that did not happen: let go of it so the library does not keep it
     * for ever. Never hides the save's own failure.
     */
    private function releaseOrphan(StoredPrivateFileDTO $stored): void
    {
        try {
            $this->store->release($stored->path);
        } catch (Throwable $exception) {
            Log::warning('Transparency document file left unused after a failed save', [
                'path' => $stored->path,
                'exception' => $exception::class,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(DocumentDataDTO $data): array
    {
        return [
            'title' => $data->title,
            'type' => $data->type->value,
            'document_date' => $data->documentDate,
            'fiscal_year' => $data->fiscalYear,
            'description' => $data->description,
            'status' => $data->status->value,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fileAttributes(StoredPrivateFileDTO $stored): array
    {
        return [
            'file_path' => $stored->path,
            'file_kind' => $stored->kind->value,
            'file_bytes' => $stored->bytes,
        ];
    }
}
