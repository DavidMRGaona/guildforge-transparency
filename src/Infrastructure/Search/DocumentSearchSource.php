<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Search;

use App\Application\Search\Contracts\ChecksSearchHits;
use App\Application\Search\Contracts\IndexedSearchSourceInterface;
use App\Application\Search\DTOs\SearchDocumentDTO;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Search\Enums\SearchAudience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Modules\Transparency\Application\DTOs\DocumentSearchDTO;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Application\Services\PortalAccessInterface;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;

/**
 * The published documents, by what the page says of each: its title, its description, its type and
 * its year. What is in the file is never read: minutes hold names, signatures and identity numbers.
 * Each opens the page of the documents looking for it, not the file, since the search only links
 * pages.
 *
 * Every hit is checked again when read, for whoever is searching: one that went back to draft or was
 * deleted, or whose block the person does not read, is taken away until the refresh catches up.
 */
final readonly class DocumentSearchSource implements ChecksSearchHits, IndexedSearchSourceInterface
{
    public const string TYPE = 'transparency.documents';

    /** DocumentItem.vue gives it to each one: two of the same title, type and year have the same address but for it */
    private const string ANCHOR = '#transparency-document-';

    private const int CHUNK = 200;

    public function __construct(
        private PortalAccessInterface $access,
        private DocumentTypesInterface $types,
        private TimezoneServiceInterface $timezone,
        private BlockSearchAudience $audience,
    ) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return (string) __('transparency::messages.documents.search.label');
    }

    public function itemLabel(): string
    {
        return (string) __('transparency::messages.documents.search.item');
    }

    public function pastLabel(): ?string
    {
        return null;
    }

    public function document(string $id): ?SearchDocumentDTO
    {
        $audience = $this->audience->of(PortalBlock::Documents);
        // PostgreSQL refuses a malformed uuid instead of finding nothing
        $document = $audience instanceof SearchAudience && Str::isUuid($id) ? $this->published()->whereKey(strtolower($id))->first() : null;

        return $audience instanceof SearchAudience && $document instanceof TransparencyDocumentModel ? $this->toDocument($document, $audience) : null;
    }

    public function documents(): iterable
    {
        $audience = $this->audience->of(PortalBlock::Documents);

        if (! $audience instanceof SearchAudience) {
            return;
        }

        foreach ($this->published()->lazyById(self::CHUNK) as $document) {
            yield $this->toDocument($document, $audience);
        }
    }

    public function visibleSearchHits(array $ids, ?object $user): array
    {
        $asked = array_values(array_filter($ids, Str::isUuid(...)));

        if ($asked === [] || ! $this->access->reads($this->access->readerOf($user), PortalBlock::Documents)) {
            return [];
        }

        $shown = $this->published()->whereKey($asked)->pluck('id')->all();

        return array_values(array_filter($ids, static fn (string $id): bool => in_array(strtolower($id), $shown, true)));
    }

    /**
     * @return Builder<TransparencyDocumentModel>
     */
    private function published(): Builder
    {
        return TransparencyDocumentModel::query()->where('status', DocumentStatus::Published->value);
    }

    private function toDocument(TransparencyDocumentModel $document, SearchAudience $audience): SearchDocumentDTO
    {
        $type = $this->types->of($document->type);
        $day = $document->document_date->format('Y-m-d');
        // The year the page of the documents lists it under
        $year = $document->fiscal_year ?? (int) substr($day, 0, 4);
        $what = (string) __('transparency::messages.documents.search.'.($document->fiscal_year === null ? 'of_year' : 'of_fiscal_year'), [
            'type' => $type->name,
            'year' => $year,
        ]);

        return new SearchDocumentDTO(
            id: $document->id,
            title: $document->title,
            body: trim($what.' '.$document->description),
            url: route('transparency.documents.index', DocumentSearchDTO::fromInput($document->title, $type->key, (string) $year)->toQuery(), false).self::ANCHOR.$document->id,
            keywords: $type->groupName,
            meta: $type->name,
            publishedAt: $this->timezone->toStorage($this->timezone->fromDisplayWallTime($day.' 00:00')),
            audience: $audience,
        );
    }
}
