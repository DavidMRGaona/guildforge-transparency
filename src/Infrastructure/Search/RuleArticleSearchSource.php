<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Search;

use App\Application\Search\Contracts\ChecksSearchHits;
use App\Application\Search\Contracts\IndexedSearchSourceInterface;
use App\Application\Search\DTOs\SearchDocumentDTO;
use App\Domain\Search\Enums\SearchAudience;
use Illuminate\Database\Eloquent\Builder;
use Modules\Transparency\Application\Services\PortalAccessInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\PortalReader;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Enums\RuleVersionStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleArticleModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;

/**
 * The articles of the statutes and the internal rules, for association members, and for anybody
 * those of the version in force of the rules the board makes public: one document per article of the
 * version in force and of the proposal, if any. Drafts never leave the panel and
 * repealed versions are read on their page, not found. The title names the rules and the article
 * («Estatutos · Artículo 12. Cuotas»), the body is the article's plain text and the address opens
 * the page at the article (with the version for a proposal).
 *
 * Every hit is checked again when read, for whoever is searching: an article whose version stopped
 * being in force or proposed (repealed, withdrawn, deleted), that is no longer in it or whose rules
 * are not public any more is taken away until the refresh catches up. A proposal's text may change
 * while proposed, but members read every proposal anyway and nobody else finds one, so a snippet of
 * its previous wording reveals nothing and is not withheld.
 */
final readonly class RuleArticleSearchSource implements ChecksSearchHits, IndexedSearchSourceInterface
{
    public const string TYPE = 'transparency.rules';

    private const int CHUNK = 200;

    private const array ARTICLE_COLUMNS = ['id', 'version_id', 'position', 'headings', 'label', 'title', 'body', 'anchor'];

    public function __construct(private PortalAccessInterface $access) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return (string) __('transparency::messages.rules.search.label');
    }

    public function itemLabel(): string
    {
        return (string) __('transparency::messages.rules.search.item');
    }

    public function pastLabel(): ?string
    {
        return null;
    }

    public function document(string $id): ?SearchDocumentDTO
    {
        $versionId = RuleArticleSearchKey::versionOf($id);
        if ($versionId === null) {
            return null;
        }

        $version = $this->searchableVersions()->whereKey($versionId)->first();
        if (! $version instanceof RuleVersionModel) {
            return null;
        }

        $key = strtolower($id);
        $anchor = RuleArticleSearchKey::plainAnchorOf($key);
        $articles = RuleArticleModel::query()
            ->where('version_id', $version->id)
            ->when($anchor !== null, static fn (Builder $query) => $query->where('anchor', $anchor))
            ->orderBy('position')
            ->get(self::ARTICLE_COLUMNS);

        foreach ($articles as $article) {
            if (RuleArticleSearchKey::of($version->id, $article->anchor) === $key) {
                return $this->toDocument($version, $article);
            }
        }

        return null;
    }

    public function documents(): iterable
    {
        foreach ($this->searchableVersions()->orderBy('id')->get() as $version) {
            $articles = RuleArticleModel::query()->where('version_id', $version->id)->select(self::ARTICLE_COLUMNS)->orderBy('position')->lazy(self::CHUNK);

            foreach ($articles as $article) {
                yield $this->toDocument($version, $article);
            }
        }
    }

    /**
     * One query: the anchors of the versions the ids name, among those the person finds.
     */
    public function visibleSearchHits(array $ids, ?object $user): array
    {
        $versionIds = array_values(array_unique(array_filter(array_map(RuleArticleSearchKey::versionOf(...), $ids))));
        if ($versionIds === []) {
            return [];
        }

        $visible = [];
        $articles = RuleArticleModel::query()
            ->whereIn('version_id', $versionIds)
            ->whereIn('version_id', $this->versionsFor($this->access->readerOf($user))->select('id'))
            ->get(['version_id', 'anchor']);

        foreach ($articles as $article) {
            $visible[RuleArticleSearchKey::of($article->version_id, $article->anchor)] = true;
        }

        return array_values(array_filter($ids, static fn (string $id): bool => isset($visible[strtolower($id)])));
    }

    /**
     * Only the columns a document shows: never the whole source text
     *
     * @return Builder<RuleVersionModel>
     */
    private function searchableVersions(): Builder
    {
        return RuleVersionModel::query()
            ->select(['id', 'kind', 'status', 'name', 'assembly_on'])
            ->whereIn('status', RuleVersionStatus::searchableValues());
    }

    /**
     * @return Builder<RuleVersionModel>
     */
    private function versionsFor(PortalReader $reader): Builder
    {
        $versions = $this->searchableVersions();

        return $reader->isMember() ? $versions : $versions
            ->where('status', RuleVersionStatus::InForce->value)
            ->whereIn('kind', array_column(array_filter(
                RuleKind::cases(),
                fn (RuleKind $kind): bool => $this->access->reads($reader, PortalBlock::ofRules($kind)),
            ), 'value'));
    }

    private function toDocument(RuleVersionModel $version, RuleArticleModel $article): SearchDocumentDTO
    {
        $proposed = $version->status === RuleVersionStatus::Proposed;
        $articleName = $article->title === null ? $article->label : $article->label.'. '.$article->title;
        $headings = implode(' · ', $article->headings);

        return new SearchDocumentDTO(
            id: RuleArticleSearchKey::of($version->id, $article->anchor),
            title: (string) __($proposed ? 'transparency::messages.rules.search.title_proposed' : 'transparency::messages.rules.search.title', [
                'rules' => $version->kind->label(),
                'article' => $articleName,
            ]),
            body: $article->body,
            url: route($version->kind->routeName(), $proposed ? ['version' => $version->id] : [], false).'#'.$article->anchor,
            keywords: $headings === '' ? null : $headings,
            meta: $proposed && $version->assembly_on !== null
                ? (string) __('transparency::messages.rules.search.proposed_for', ['date' => $version->assembly_on->format('d/m/Y')])
                : $version->name,
            audience: ! $proposed && $this->access->reads(PortalReader::Visitor, PortalBlock::ofRules($version->kind))
                ? SearchAudience::Public
                : SearchAudience::Members,
        );
    }
}
