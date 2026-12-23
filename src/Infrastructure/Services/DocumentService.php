<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\PrivateFiles\DTOs\StoredPrivateFileDTO;
use App\Application\PrivateFiles\Services\PrivateFileStoreInterface;
use App\Application\Services\TimezoneServiceInterface;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Transparency\Application\DTOs\DocumentDataDTO;
use Modules\Transparency\Application\DTOs\DocumentTypeDTO;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Application\Services\PublicationNoticesInterface;
use Modules\Transparency\Domain\DocumentRules;
use Modules\Transparency\Domain\Enums\AnnouncedThing;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentRefusal;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\MinutesApproval;
use Modules\Transparency\Domain\Exceptions\DocumentNotFoundException;
use Modules\Transparency\Domain\Exceptions\DocumentRefusedException;
use Modules\Transparency\Domain\Notices\Publication;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentTypeModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Throwable;

final readonly class DocumentService implements DocumentServiceInterface
{
    public function __construct(
        private PrivateFileStoreInterface $store,
        private TimezoneServiceInterface $timezone,
        private PublicationNoticesInterface $notices,
    ) {}

    public function create(DocumentDataDTO $data, string $localFile, bool $silently = false): string
    {
        $this->assertAssemblyExists($data->assemblyId);
        $this->assertTypeTakes($data->type);
        $stored = $this->storeFile($localFile);

        try {
            return DB::transaction(function () use ($data, $stored, $silently): string {
                $this->assertTypeTakes($data->type);
                $document = TransparencyDocumentModel::query()->create([...$this->attributes($data), ...$this->fileAttributes($stored)]);
                $this->announce($document, $silently);

                return $document->id;
            });
        } catch (Throwable $exception) {
            $this->releaseOrphan($stored);

            throw $exception;
        }
    }

    public function update(string $id, DocumentDataDTO $data, ?string $localFile = null, bool $silently = false): void
    {
        // Before storing anything: a document deleted or approved meanwhile must not leave a file behind
        $current = $this->find($id);
        $this->assertChangeAllowed($current, $data, $localFile !== null);

        // The assembly already linked stays even if it was cancelled since: editing the title never fails for it
        if ($data->assemblyId !== $current->assembly_id) {
            $this->assertAssemblyExists($data->assemblyId);
        }

        if ($data->type->key !== $current->type) {
            $this->assertTypeTakes($data->type);
        }

        $stored = $localFile !== null ? $this->storeFile($localFile) : null;

        try {
            DB::transaction(function () use ($id, $data, $stored, $silently): void {
                $document = $this->find($id, lock: true);
                // Again under the lock: it may have been approved since the first look
                $this->assertChangeAllowed($document, $data, $stored instanceof StoredPrivateFileDTO);

                if ($data->type->key !== $document->type) {
                    $this->assertTypeTakes($data->type);
                }

                $previous = $document->file_path;
                $document->fill($this->attributes($data));

                if ($stored instanceof StoredPrivateFileDTO) {
                    $document->fill($this->fileAttributes($stored));
                }

                $document->save();

                if ($document->wasChanged('status')) {
                    $this->announce($document, $silently);
                }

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
            $this->notices->forget(new Publication(AnnouncedThing::Document, $document->id));
            $this->store->release($path);
        });
    }

    public function approve(string $id, string $approvedOn, ?string $approvingAssemblyId, ?string $seenFilePath = null): void
    {
        $document = $this->find($id);

        if ($document->type !== DocumentType::Minutes->value) {
            throw new DocumentRefusedException(DocumentRefusal::NotMinutes);
        }

        if ($document->approved_on !== null) {
            throw new DocumentRefusedException(DocumentRefusal::AlreadyApproved);
        }

        $day = $this->approvalDay($approvedOn);

        if ($day < $document->document_date->format('Y-m-d')) {
            throw new DocumentRefusedException(DocumentRefusal::ApprovalBeforeDocument);
        }

        $assembly = $this->approvingAssembly($approvingAssemblyId, $document, $day);

        // Only while still pending minutes, and with the file that was looked at when approving:
        // two approvals at once write one, and a file replaced meanwhile is not approved unseen
        $query = TransparencyDocumentModel::query()
            ->whereKey($document->id)
            ->where('type', DocumentType::Minutes->value)
            ->whereNull('approved_on');

        if ($seenFilePath !== null) {
            $query->where('file_path', $seenFilePath);
        }

        $changed = $query->update(['approved_on' => $day, 'approving_assembly_id' => $assembly, 'visible_changed_at' => now(), 'updated_at' => now()]);

        if ($changed === 0) {
            throw $this->whyNotApproved($document->id, $seenFilePath);
        }
    }

    public function withdrawApproval(string $id): void
    {
        $document = $this->find($id);

        $changed = TransparencyDocumentModel::query()
            ->whereKey($document->id)
            ->whereNotNull('approved_on')
            ->update(['approved_on' => null, 'approving_assembly_id' => null, 'visible_changed_at' => now(), 'updated_at' => now()]);

        if ($changed === 0) {
            throw new DocumentRefusedException(DocumentRefusal::NotApproved);
        }
    }

    /**
     * Members are told of a document the first time it is published, and the notices that name it go
     * when it is unpublished
     */
    private function announce(TransparencyDocumentModel $document, bool $silently): void
    {
        $publication = new Publication(AnnouncedThing::Document, $document->id);

        $document->status === DocumentStatus::Published
            ? $this->notices->published($publication, $silently)
            : $this->notices->takenDown($publication);
    }

    /**
     * What changed between reading the minutes and approving them
     */
    private function whyNotApproved(string $id, ?string $seenFilePath): DocumentNotFoundException|DocumentRefusedException
    {
        $document = TransparencyDocumentModel::query()->whereKey($id)->first();

        return match (true) {
            ! $document instanceof TransparencyDocumentModel => DocumentNotFoundException::withId($id),
            $document->type !== DocumentType::Minutes->value => new DocumentRefusedException(DocumentRefusal::NotMinutes),
            $document->approved_on !== null => new DocumentRefusedException(DocumentRefusal::AlreadyApproved),
            $seenFilePath !== null && $document->file_path !== $seenFilePath => new DocumentRefusedException(DocumentRefusal::FileReplacedMeanwhile),
            default => new DocumentRefusedException(DocumentRefusal::AlreadyApproved),
        };
    }

    /**
     * The assembly that approved the minutes, when one is given: held already, on a day (display
     * zone) not after the approval, and not before the assembly the minutes record.
     */
    private function approvingAssembly(?string $id, TransparencyDocumentModel $minutes, string $approvedOn): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }

        $assembly = Str::isUuid($id) ? AssemblyModel::query()->whereKey(Str::lower($id))->first() : null;

        if (! $assembly instanceof AssemblyModel) {
            throw new DocumentRefusedException(DocumentRefusal::AssemblyNotFound);
        }

        if ($assembly->status !== AssemblyStatus::Held) {
            throw new DocumentRefusedException(DocumentRefusal::ApprovingAssemblyNotHeld);
        }

        if ($this->timezone->toDisplay($assembly->held_at)->format('Y-m-d') > $approvedOn) {
            throw new DocumentRefusedException(DocumentRefusal::ApprovalBeforeAssembly);
        }

        $recorded = $minutes->assembly_id !== null ? AssemblyModel::query()->whereKey($minutes->assembly_id)->first() : null;

        if ($recorded instanceof AssemblyModel && $assembly->held_at->lt($recorded->held_at)) {
            throw new DocumentRefusedException(DocumentRefusal::ApprovingAssemblyBeforeRecorded);
        }

        return $assembly->id;
    }

    /**
     * Approved minutes keep the file the assembly approved and stay minutes
     */
    private function assertChangeAllowed(TransparencyDocumentModel $document, DocumentDataDTO $data, bool $newFile): void
    {
        if ($document->approval() !== MinutesApproval::Approved) {
            return;
        }

        if ($newFile) {
            throw new DocumentRefusedException(DocumentRefusal::ApprovedFileLocked);
        }

        if (! $data->type->is(DocumentType::Minutes)) {
            throw new DocumentRefusedException(DocumentRefusal::ApprovedTypeLocked);
        }
    }

    /**
     * A type a document may be given now: still there, in use and sorted as when the document was
     * written. Its row stays locked to the end of the transaction: whoever deletes it, or changes how
     * it sorts, waits and counts this document (DocumentTypeService). One of the platform's nobody
     * changed has no row, and can never go.
     */
    private function assertTypeTakes(DocumentTypeDTO $type): void
    {
        $row = DocumentTypeModel::query()->whereKey($type->key)->sharedLock()->first();

        if (! $row instanceof DocumentTypeModel) {
            if (! $type->platform instanceof DocumentType) {
                throw new DocumentRefusedException(DocumentRefusal::TypeGone);
            }

            return;
        }

        if (! $row->in_use) {
            throw new DocumentRefusedException(DocumentRefusal::TypeNotInUse);
        }

        if (! $type->platform instanceof DocumentType && $row->by_fiscal_year !== $type->byFiscalYear) {
            throw new DocumentRefusedException(DocumentRefusal::TypeChangedMeanwhile);
        }
    }

    /**
     * An assembly that exists and is not cancelled (a cancelled one neither is recorded nor approves)
     */
    private function assertAssemblyExists(?string $id): void
    {
        if ($id === null) {
            return;
        }

        $exists = Str::isUuid($id) && AssemblyModel::query()
            ->whereKey(Str::lower($id))
            ->where('status', '!=', AssemblyStatus::Cancelled->value)
            ->exists();

        if (! $exists) {
            throw new DocumentRefusedException(DocumentRefusal::AssemblyNotFound);
        }
    }

    /**
     * A calendar day that exists and is not after today in the display zone
     */
    private function approvalDay(string $value): string
    {
        $day = trim($value);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day);

        if ($date === false || $date->format('Y-m-d') !== $day || $day > $this->timezone->today()->format('Y-m-d')) {
            throw new DocumentRefusedException(DocumentRefusal::InvalidApprovalDate);
        }

        return $day;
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
            'type' => $data->type->key,
            'document_date' => $data->documentDate,
            'fiscal_year' => $data->fiscalYear,
            'description' => $data->description,
            'status' => $data->status->value,
            'assembly_id' => $data->assemblyId,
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
