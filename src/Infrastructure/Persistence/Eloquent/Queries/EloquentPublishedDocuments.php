<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Queries;

use Illuminate\Support\Str;
use Modules\Transparency\Application\DTOs\DownloadableDocumentDTO;
use Modules\Transparency\Application\DTOs\PortalDocumentDTO;
use Modules\Transparency\Application\DTOs\PortalDocumentGroupDTO;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Modules\Transparency\Infrastructure\Services\UpdateDay;

final readonly class EloquentPublishedDocuments implements PublishedDocumentsInterface
{
    public function __construct(
        private UpdateDay $updateDay,
        private DocumentTypesInterface $types,
    ) {}

    public function groups(): array
    {
        $documents = TransparencyDocumentModel::query()
            ->where('status', DocumentStatus::Published->value)
            ->orderByDesc('document_date')
            ->orderByDesc('created_at')
            ->orderBy('title')
            ->get();

        $groups = [];

        // One of an unknown type is among the other documents
        $byType = $documents->groupBy(fn (TransparencyDocumentModel $document): string => $this->types->of($document->type)->key);

        foreach ($this->types->all() as $type) {
            $ofType = $byType->get($type->key);

            if ($ofType === null) {
                continue;
            }

            if ($type->byFiscalYear) {
                // Stable: within a year, the date order above is kept
                $ofType = $ofType->sortByDesc(static fn (TransparencyDocumentModel $document): int => $document->fiscal_year ?? 0);
            }

            $groups[] = new PortalDocumentGroupDTO($type, array_values($ofType->map($this->toPortal(...))->all()));
        }

        return $groups;
    }

    public function find(string $id): ?DownloadableDocumentDTO
    {
        // PostgreSQL refuses a malformed uuid instead of finding nothing
        if (! Str::isUuid($id)) {
            return null;
        }

        $document = TransparencyDocumentModel::query()
            ->whereKey(strtolower($id))
            ->where('status', DocumentStatus::Published->value)
            ->first();

        return $document instanceof TransparencyDocumentModel
            ? new DownloadableDocumentDTO($document->id, $document->title, $document->file_path, $document->file_kind)
            : null;
    }

    private function toPortal(TransparencyDocumentModel $document): PortalDocumentDTO
    {
        return new PortalDocumentDTO(
            id: $document->id,
            title: $document->title,
            date: $document->document_date->format('Y-m-d'),
            fiscalYear: $document->fiscal_year,
            description: $document->description,
            kind: $document->file_kind->label(),
            bytes: $document->file_bytes,
            url: route('transparency.documents.download', ['document' => $document->id], absolute: false),
            approval: $document->approvalForMembers(),
            updatedOn: $this->updateDay->of($document->visible_changed_at),
        );
    }
}
