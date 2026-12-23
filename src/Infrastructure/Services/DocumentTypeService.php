<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Transparency\Application\DTOs\DocumentTypeDataDTO;
use Modules\Transparency\Application\DTOs\DocumentTypeDTO;
use Modules\Transparency\Application\Services\DocumentTypeServiceInterface;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Domain\DocumentTypeRules;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\DocumentTypeRefusal;
use Modules\Transparency\Domain\Exceptions\DocumentTypeRefusedException;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentTypeModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;

final readonly class DocumentTypeService implements DocumentTypeServiceInterface
{
    public function __construct(private DocumentTypesInterface $types) {}

    public function create(DocumentTypeDataDTO $data): string
    {
        return $this->changing(function () use ($data): string {
            $types = $this->types->all();

            if (count($types) >= DocumentTypeRules::MAX_TYPES) {
                throw new DocumentTypeRefusedException(DocumentTypeRefusal::TooMany);
            }

            $this->assertNamesFree($data->name, $data->groupName);
            $key = DocumentTypeRules::OWN_KEY_PREFIX.Str::lower((string) Str::ulid());
            DocumentTypeModel::query()->create([
                'key' => $key,
                'name' => $data->name,
                'group_name' => $data->groupName,
                'description' => $data->description,
                'by_fiscal_year' => $data->byFiscalYear,
                'position' => $this->placeForAnother(array_last($types)),
            ]);

            return $key;
        });
    }

    public function update(string $key, DocumentTypeDataDTO $data): void
    {
        $this->changing(function () use ($key, $data): void {
            $type = $this->locked($key);
            $this->assertNamesFree($data->name, $data->groupName, $key);

            if ($type->platform instanceof DocumentType) {
                if ($data->byFiscalYear !== $type->byFiscalYear) {
                    throw new DocumentTypeRefusedException(DocumentTypeRefusal::OfThePlatform);
                }

                $this->row($key)->fill([
                    'name' => $data->name === $type->platform->originalName() ? null : $data->name,
                    'group_name' => $data->groupName === $type->platform->originalGroupName() ? null : $data->groupName,
                ])->save();

                return;
            }

            if ($data->byFiscalYear !== $type->byFiscalYear) {
                $this->assertWithoutDocuments($key, DocumentTypeRefusal::SortingLocked);
            }

            $this->row($key)->fill([
                'name' => $data->name,
                'group_name' => $data->groupName,
                'description' => $data->description,
                'by_fiscal_year' => $data->byFiscalYear,
            ])->save();
        });
    }

    public function restoreNames(string $key): void
    {
        $this->changing(function () use ($key): void {
            $type = $this->locked($key);

            if ($type->platform instanceof DocumentType) {
                $this->assertNamesFree($type->platform->originalName(), $type->platform->originalGroupName(), $key);
                $this->row($key)->fill(['name' => null, 'group_name' => null])->save();
            }
        });
    }

    public function stopUsing(string $key): void
    {
        $this->changing(function () use ($key): void {
            if ($this->locked($key)->is(DocumentType::Other)) {
                throw new DocumentTypeRefusedException(DocumentTypeRefusal::AlwaysInUse);
            }

            $this->row($key)->fill(['in_use' => false])->save();
        });
    }

    public function useAgain(string $key): void
    {
        $this->changing(function () use ($key): void {
            $this->locked($key);
            $this->row($key)->fill(['in_use' => true])->save();
        });
    }

    public function reorder(array $keys): void
    {
        $this->changing(function () use ($keys): void {
            $current = array_column($this->types->all(), 'key');
            $given = $keys;
            sort($current);
            sort($given);

            if ($given !== $current) {
                throw new DocumentTypeRefusedException(DocumentTypeRefusal::ListChanged);
            }

            $this->place($keys);
        });
    }

    public function delete(string $key): void
    {
        $this->changing(function () use ($key): void {
            if ($this->locked($key)->platform instanceof DocumentType) {
                throw new DocumentTypeRefusedException(DocumentTypeRefusal::OfThePlatform);
            }

            $this->assertWithoutDocuments($key, DocumentTypeRefusal::HasDocuments);
            $this->row($key)->delete();
        });
    }

    public function documentCounts(): array
    {
        $counts = array_fill_keys(array_column($this->types->all(), 'key'), 0);
        $stored = TransparencyDocumentModel::query()->toBase()->selectRaw('type, count(*) as documents')->groupBy('type')->pluck('documents', 'type');

        foreach ($stored as $key => $documents) {
            $counts[$this->types->of((string) $key)->key] += is_numeric($documents) ? (int) $documents : 0;
        }

        return $counts;
    }

    /**
     * One change at a time, on the types as they are once its turn comes.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $change
     * @return TResult
     */
    private function changing(Closure $change): mixed
    {
        try {
            return DB::transaction(function () use ($change): mixed {
                DocumentTypeModel::lockList();
                $this->types->reload();

                return $change();
            });
        } finally {
            $this->types->reload();
        }
    }

    /**
     * The type as it is, its row locked: a document being given it (DocumentService) either got here
     * first, and is counted, or waits and finds what this change leaves.
     */
    private function locked(string $key): DocumentTypeDTO
    {
        DocumentTypeModel::query()->whereKey($key)->lockForUpdate()->first();

        return $this->types->find($key) ?? throw new DocumentTypeRefusedException(DocumentTypeRefusal::Gone);
    }

    /** Its row, or a new one for one of the platform's nobody had changed */
    private function row(string $key): DocumentTypeModel
    {
        return DocumentTypeModel::query()->firstOrNew(['key' => $key]);
    }

    private function assertNamesFree(string $name, string $groupName, ?string $exceptKey = null): void
    {
        foreach ($this->types->all() as $type) {
            if ($type->key === $exceptKey) {
                continue;
            }

            if (DocumentTypeRules::comparable($type->name) === DocumentTypeRules::comparable($name)) {
                throw new DocumentTypeRefusedException(DocumentTypeRefusal::NameTaken);
            }

            if (DocumentTypeRules::comparable($type->groupName) === DocumentTypeRules::comparable($groupName)) {
                throw new DocumentTypeRefusedException(DocumentTypeRefusal::GroupNameTaken);
            }
        }
    }

    private function assertWithoutDocuments(string $key, DocumentTypeRefusal $refusal): void
    {
        $documents = TransparencyDocumentModel::query()->where('type', $key)->count();

        if ($documents > 0) {
            throw new DocumentTypeRefusedException($refusal, $documents);
        }
    }

    /**
     * Writes the places of an order. «Otro documento» at the end has none, so what is created later
     * goes before it.
     *
     * @param  list<string>  $keys
     */
    private function place(array $keys): void
    {
        $last = array_last($keys);

        foreach ($keys as $index => $key) {
            $this->row($key)->fill(['position' => $key === DocumentType::Other->value && $key === $last ? null : $index + 1])->save();
        }
    }

    /** After every other type, but before «Otro documento» while it closes the list */
    private function placeForAnother(?DocumentTypeDTO $last): int
    {
        if ($last?->is(DocumentType::Other) === true) {
            $this->row(DocumentType::Other->value)->fill(['position' => null])->save();
        }

        $highest = DocumentTypeModel::query()->max('position');

        return max(is_numeric($highest) ? (int) $highest : 0, count(DocumentType::cases()) - 1) + 1;
    }
}
