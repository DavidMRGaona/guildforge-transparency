<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Infrastructure\Support\DailyWarnings;
use Illuminate\Contracts\Cache\Repository as Cache;
use Modules\Transparency\Application\DTOs\DocumentTypeDTO;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentTypeModel;

/**
 * Bound scoped: every row of a table and every line of a notice asks for its type.
 */
final class EloquentDocumentTypes implements DocumentTypesInterface
{
    private const string WARNINGS = 'transparency:document-types:warned:';

    /** «Otros documentos» closes the list until somebody moves it */
    private const int LAST = PHP_INT_MAX;

    /** @var array<string, DocumentTypeModel>|null */
    private ?array $rows = null;

    private readonly DailyWarnings $warnings;

    public function __construct()
    {
        $this->warnings = new DailyWarnings(self::WARNINGS, static fn (): Cache => app(Cache::class));
    }

    public function all(): array
    {
        $rows = $this->rows();
        $types = [];
        $places = [];

        foreach (DocumentType::cases() as $index => $platform) {
            $row = $rows[$platform->value] ?? null;
            $types[] = $this->ofPlatform($platform, $row);
            $places[] = $row->position ?? ($platform === DocumentType::Other ? self::LAST : $index + 1);
        }

        foreach ($rows as $row) {
            if (DocumentType::tryFrom($row->key) === null) {
                $types[] = $this->own($row);
                $places[] = $row->position ?? self::LAST;
            }
        }

        // Stable: on the same place, the platform's first
        asort($places);

        return array_map(static fn (int $index): DocumentTypeDTO => $types[$index], array_keys($places));
    }

    public function offered(?string $current = null): array
    {
        return array_values(array_filter($this->all(), static fn (DocumentTypeDTO $type): bool => $type->inUse || $type->key === $current));
    }

    public function find(string $key): ?DocumentTypeDTO
    {
        $platform = DocumentType::tryFrom($key);
        $row = $this->rows()[$key] ?? null;

        return match (true) {
            $platform instanceof DocumentType => $this->ofPlatform($platform, $row),
            $row instanceof DocumentTypeModel => $this->own($row),
            default => null,
        };
    }

    public function of(string $key): DocumentTypeDTO
    {
        $type = $this->find($key);

        if ($type instanceof DocumentTypeDTO) {
            return $type;
        }

        $this->warnings->warn($key, 'Transparency document of a type that does not exist, shown as another document', ['type' => $key]);

        return $this->ofPlatform(DocumentType::Other, $this->rows()[DocumentType::Other->value] ?? null);
    }

    public function reload(): void
    {
        $this->rows = null;
    }

    /**
     * @return array<string, DocumentTypeModel>
     */
    private function rows(): array
    {
        if ($this->rows === null) {
            $rows = [];

            foreach (DocumentTypeModel::query()->orderBy('key')->get() as $row) {
                $rows[$row->key] = $row;
            }

            // Only once read: a query that fails is asked again
            $this->rows = $rows;
        }

        return $this->rows;
    }

    private function ofPlatform(DocumentType $type, ?DocumentTypeModel $row): DocumentTypeDTO
    {
        return new DocumentTypeDTO(
            key: $type->value,
            name: $row->name ?? $type->originalName(),
            groupName: $row->group_name ?? $type->originalGroupName(),
            byFiscalYear: $type->requiresFiscalYear(),
            inUse: $type === DocumentType::Other || ($row->in_use ?? true),
            platform: $type,
            renamed: $row?->name !== null || $row?->group_name !== null,
        );
    }

    private function own(DocumentTypeModel $row): DocumentTypeDTO
    {
        return new DocumentTypeDTO($row->key, (string) $row->name, (string) $row->group_name, $row->by_fiscal_year === true, $row->in_use, description: $row->description);
    }
}
