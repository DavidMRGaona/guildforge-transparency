<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Modules\Transparency\Application\DTOs\DocumentPageDTO;
use Modules\Transparency\Application\DTOs\DocumentSearchDTO;
use Modules\Transparency\Application\DTOs\DocumentTypeCountDTO;
use Modules\Transparency\Application\DTOs\DocumentTypeDTO;
use Modules\Transparency\Application\DTOs\DownloadableDocumentDTO;
use Modules\Transparency\Application\DTOs\PortalDocumentDTO;
use Modules\Transparency\Application\DTOs\PortalDocumentGroupDTO;
use Modules\Transparency\Application\DTOs\PortalDocumentsDTO;
use Modules\Transparency\Application\DTOs\PortalDocumentsSummaryDTO;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\PortalDocumentsRules;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Modules\Transparency\Infrastructure\Services\UpdateDay;
use Normalizer;

final readonly class EloquentPublishedDocuments implements PublishedDocumentsInterface
{
    /**
     * The year a document is listed under: the fiscal one, which only the types that go by it keep,
     * or the one of its date. The same expression for PostgreSQL and SQLite.
     */
    private const string YEAR = 'coalesce(fiscal_year, cast(substr(cast(document_date as varchar(10)), 1, 4) as integer))';

    public function __construct(
        private UpdateDay $updateDay,
        private DocumentTypesInterface $types,
    ) {}

    public function overview(): PortalDocumentsDTO
    {
        $counted = $this->published()->toBase()
            ->selectRaw('type, count(*) as documents, max(visible_changed_at) as changed')
            ->groupBy('type')
            ->get();
        $total = (int) $counted->sum('documents');
        $updatedOn = $this->updateDay->of(...array_map(
            static fn (mixed $changed) => is_string($changed) ? Date::parse($changed) : null,
            $counted->pluck('changed')->all(),
        ));

        if (PortalDocumentsRules::portalShowsAll($total)) {
            return new PortalDocumentsDTO($total === 0 ? [] : $this->groups(), null, $updatedOn);
        }

        $latest = $this->newestFirst($this->published())->limit(PortalDocumentsRules::LATEST)->get();

        return new PortalDocumentsDTO([], new PortalDocumentsSummaryDTO(
            $total,
            array_values($latest->map($this->toPortalWithType(...))->all()),
            $this->typesOf($counted->pluck('documents', 'type')->all()),
        ), $updatedOn);
    }

    public function search(DocumentSearchDTO $search): DocumentPageDTO
    {
        $types = $this->typesOf($this->published()->toBase()->selectRaw('type, count(*) as documents')->groupBy('type')->pluck('documents', 'type')->all());
        $years = array_map(intval(...), array_values(
            $this->published()->toBase()->selectRaw(self::YEAR.' as year')->distinct()->orderByDesc('year')->pluck('year')->all(),
        ));

        // One without published documents is not even named: it may have drafts
        $type = array_find($types, static fn (DocumentTypeCountDTO $count): bool => $count->type->key === $search->type)?->type;
        $year = in_array($search->year, $years, true) ? $search->year : null;

        $found = $this->filtered($type, $year);

        if ($search->text !== '') {
            $found->whereKey($this->matching($found->clone(), $search->text));
        }

        $total = $found->count();
        $pages = max(1, (int) ceil($total / PortalDocumentsRules::PER_PAGE));
        $page = min($search->page, $pages);
        $shown = $this->inPageOrder($found)->forPage($page, PortalDocumentsRules::PER_PAGE)->get();

        return new DocumentPageDTO($total, $page, $pages, $this->byYear($shown), $types, $years, $search->text, $type?->key, $year);
    }

    public function searchFor(array $ids): ?DocumentSearchDTO
    {
        if ($ids === [] || PortalDocumentsRules::portalShowsAll($this->published()->count())) {
            return null;
        }

        $documents = $this->published()->whereKey($ids)->get(['id', 'type', 'document_date', 'fiscal_year']);
        $types = $documents->map(fn (TransparencyDocumentModel $document): DocumentTypeDTO => $this->types->of($document->type))->keyBy('key');
        $type = $types->first();

        if (! $type instanceof DocumentTypeDTO || $types->count() > 1) {
            return null;
        }

        $years = array_unique($documents->map($this->yearOf(...))->all());
        $year = count($years) === 1 ? array_first($years) : null;
        // As the page cuts them: one may be far from the first one
        $places = $this->inPageOrder($this->filtered($type, $year))->toBase()->pluck('id')->intersect($documents->modelKeys())->keys();
        $pages = $places->map(static fn (int $place): int => intdiv($place, PortalDocumentsRules::PER_PAGE) + 1)->unique();

        return DocumentSearchDTO::filtered($type->key, $year, $pages->count() === 1 ? $pages->sole() : 1);
    }

    public function find(string $id): ?DownloadableDocumentDTO
    {
        // PostgreSQL refuses a malformed uuid instead of finding nothing
        if (! Str::isUuid($id)) {
            return null;
        }

        $document = $this->published()->whereKey(strtolower($id))->first();

        return $document instanceof TransparencyDocumentModel
            ? new DownloadableDocumentDTO($document->id, $document->title, $document->file_path, $document->file_kind)
            : null;
    }

    /**
     * @return Builder<TransparencyDocumentModel>
     */
    private function published(): Builder
    {
        return TransparencyDocumentModel::query()->where('status', DocumentStatus::Published->value);
    }

    /**
     * @return Builder<TransparencyDocumentModel>
     */
    private function filtered(?DocumentTypeDTO $type, ?int $year): Builder
    {
        $documents = $this->published();

        if ($type instanceof DocumentTypeDTO) {
            $this->ofType($documents, $type);
        }

        if ($year !== null) {
            $documents->whereRaw(self::YEAR.' = ?', [$year]);
        }

        return $documents;
    }

    /**
     * @param  Builder<TransparencyDocumentModel>  $documents
     * @return Builder<TransparencyDocumentModel>
     */
    private function inPageOrder(Builder $documents): Builder
    {
        return $this->newestFirst($documents->orderByRaw(self::YEAR.' desc'));
    }

    /**
     * Of two alike, always the same one first, or a page could repeat it
     *
     * @param  Builder<TransparencyDocumentModel>  $documents
     * @return Builder<TransparencyDocumentModel>
     */
    private function newestFirst(Builder $documents): Builder
    {
        return $documents->orderByDesc('document_date')->orderByDesc('created_at')->orderBy('title')->orderByDesc('id');
    }

    /**
     * @return list<PortalDocumentGroupDTO>
     */
    private function groups(): array
    {
        // One of an unknown type is among the other documents
        $byType = $this->newestFirst($this->published())->get()
            ->groupBy(fn (TransparencyDocumentModel $document): string => $this->types->of($document->type)->key);
        $groups = [];

        foreach ($this->types->all() as $type) {
            $ofType = $byType->get($type->key);

            if ($ofType === null) {
                continue;
            }

            if ($type->byFiscalYear) {
                // Stable: within a year, the date order above is kept
                $ofType = $ofType->sortByDesc(static fn (TransparencyDocumentModel $document): int => $document->fiscal_year ?? 0);
            }

            $groups[] = new PortalDocumentGroupDTO($type, array_values($ofType->map(fn (TransparencyDocumentModel $document): PortalDocumentDTO => $this->toPortal($document))->all()));
        }

        return $groups;
    }

    /**
     * @param  array<array-key, mixed>  $documents  how many there are by stored key
     * @return list<DocumentTypeCountDTO> in the association's order, those of an unknown key among the other ones
     */
    private function typesOf(array $documents): array
    {
        $counts = [];

        foreach ($documents as $key => $count) {
            $known = $this->types->of((string) $key)->key;
            $counts[$known] = ($counts[$known] ?? 0) + (is_numeric($count) ? (int) $count : 0);
        }

        $types = [];

        foreach ($this->types->all() as $type) {
            if (isset($counts[$type->key])) {
                $types[] = new DocumentTypeCountDTO($type, $counts[$type->key]);
            }
        }

        return $types;
    }

    /**
     * @param  Builder<TransparencyDocumentModel>  $documents
     */
    private function ofType(Builder $documents, DocumentTypeDTO $type): void
    {
        $type->is(DocumentType::Other)
            ? $documents->whereNotIn('type', array_values(array_diff(array_column($this->types->all(), 'key'), [$type->key])))
            : $documents->where('type', $type->key);
    }

    /**
     * Compared here and not by the database: neither PostgreSQL nor SQLite leaves the accents out by
     * itself, and an archive of hundreds of titles is read in one go.
     *
     * @param  Builder<TransparencyDocumentModel>  $documents
     * @return list<string> ids
     */
    private function matching(Builder $documents, string $text): array
    {
        $words = array_map(fn (string $word): string => trim($this->comparable($word)), explode(' ', $text));
        $ids = [];

        // One with nothing to compare is in no document, not in every one
        if (in_array('', $words, true)) {
            return [];
        }

        foreach ($documents->toBase()->get(['id', 'title', 'description']) as $document) {
            $written = $this->comparable($document->title.' '.$document->description);

            if (array_all($words, static fn (string $word): bool => str_contains($written, $word))) {
                $ids[] = (string) $document->id;
            }
        }

        return $ids;
    }

    /**
     * Without accents nor capitals. What has no letter in ASCII (an emoji, another alphabet) stays as
     * it is: left out, looking for it would find everything.
     */
    private function comparable(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        $composed = Normalizer::normalize($text, Normalizer::FORM_KC);
        $text = (string) preg_replace_callback(
            '/[^\x00-\x7F]/u',
            static function (array $character): string {
                $letters = Str::ascii($character[0]);

                return $letters === '' ? $character[0] : $letters;
            },
            $composed === false ? $text : $composed,
        );

        // Marks on their own: an accent with no letter to go with, how an emoji is drawn
        return mb_strtolower((string) preg_replace('/\p{Mn}+/u', '', $text));
    }

    /**
     * @param  Collection<int, TransparencyDocumentModel>  $documents
     * @return list<array{year: int, documents: list<PortalDocumentDTO>}>
     */
    private function byYear(Collection $documents): array
    {
        $years = [];

        foreach ($documents as $document) {
            $years[$this->yearOf($document)][] = $this->toPortalWithType($document);
        }

        return array_map(static fn (int $year, array $ofYear): array => ['year' => $year, 'documents' => $ofYear], array_keys($years), array_values($years));
    }

    /** The same as YEAR, of one already read */
    private function yearOf(TransparencyDocumentModel $document): int
    {
        return $document->fiscal_year ?? (int) $document->document_date->format('Y');
    }

    private function toPortalWithType(TransparencyDocumentModel $document): PortalDocumentDTO
    {
        return $this->toPortal($document, $this->types->of($document->type)->name);
    }

    private function toPortal(TransparencyDocumentModel $document, ?string $type = null): PortalDocumentDTO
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
            type: $type,
        );
    }
}
