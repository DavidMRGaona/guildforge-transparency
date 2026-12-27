<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Search;

use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentTypeModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;

/**
 * Keeps the search documents of the published documents in line with their rows and with the names of
 * their types. Only what a search document shows counts; a draft the source drops itself when
 * refreshed.
 */
final class RefreshDocumentSearchDocuments
{
    /** What a search document shows of the document */
    private const array SHOWN = ['title', 'type', 'document_date', 'fiscal_year', 'description', 'status'];

    /** And of its type */
    private const array SHOWN_OF_TYPE = ['name', 'group_name'];

    public static function register(): void
    {
        TransparencyDocumentModel::created(self::refresh(...));

        TransparencyDocumentModel::updated(static function (TransparencyDocumentModel $document): void {
            if ($document->wasChanged(self::SHOWN)) {
                self::refresh($document);
            }
        });

        TransparencyDocumentModel::deleted(static function (TransparencyDocumentModel $document): void {
            self::documents()->forget($document->id);
        });

        // One of the platform's has a row only once somebody changes it
        DocumentTypeModel::created(self::refreshOfType(...));

        DocumentTypeModel::updated(static function (DocumentTypeModel $type): void {
            if ($type->wasChanged(self::SHOWN_OF_TYPE)) {
                self::refreshOfType($type);
            }
        });
    }

    /** Every one again: the settings changed who finds them */
    public static function all(): void
    {
        self::documents()->all(static fn (): array => self::publishedIds());
    }

    private static function refresh(TransparencyDocumentModel $document): void
    {
        $id = $document->id;
        self::documents()->refresh(static fn (): array => [$id]);
    }

    private static function refreshOfType(DocumentTypeModel $type): void
    {
        $key = $type->key;
        self::documents()->refresh(static function () use ($key): array {
            // Read before the change by whoever made it
            resolve(DocumentTypesInterface::class)->reload();

            return self::publishedIds($key);
        });
    }

    /**
     * @return list<string>
     */
    private static function publishedIds(?string $type = null): array
    {
        $documents = TransparencyDocumentModel::query()->where('status', DocumentStatus::Published->value);

        if ($type !== null) {
            $documents->where('type', $type);
        }

        return array_values(array_map(strval(...), $documents->orderBy('id')->pluck('id')->all()));
    }

    private static function documents(): StoredSearchDocuments
    {
        return new StoredSearchDocuments(DocumentSearchSource::TYPE, 'the documents');
    }
}
