<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Application\Search\DTOs\SearchDocumentDTO;
use App\Application\Search\DTOs\SearchSyncResultDTO;
use App\Application\Search\Services\SearchIndexerInterface;
use App\Application\Search\Services\SearchSourceRegistryInterface;
use App\Domain\Search\Enums\SearchAudience;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Infrastructure\Search\Index\NullSearchIndexWriter;
use App\Infrastructure\Search\Index\SearchIndexWriterInterface;
use App\Infrastructure\Search\Persistence\Eloquent\Models\SearchDocumentModel;
use DateTimeImmutable;
use Illuminate\Support\Facades\Log;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\DTOs\RuleVersionChangesDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleArticleModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;
use Modules\Transparency\Infrastructure\Search\RuleArticleSearchKey;
use Modules\Transparency\Infrastructure\Search\RuleArticleSearchSource;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\RecordingSearchIndexer;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;

/**
 * What the rules offer the site search: one document per article of the version in force and of
 * the proposal, for association members (for everybody that of public rules in force), never drafts or repealed versions; every change of a
 * version refreshes them, and a hit is checked again when it is read.
 */
final class RuleSearchIndexTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesRuleVersions;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private const string STATUTES = "TÍTULO I. GENERAL\nArtículo 1. Nombre.\nSe llama Ejemplo.\nArtículo 2. Cuotas.\nLas cuotas se pagan cada año.";

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(new DateTimeImmutable('2027-03-10 12:00:00'));
        // Only the stored documents, never a real engine
        $this->app->instance(SearchIndexWriterInterface::class, new NullSearchIndexWriter);
    }

    public function test_the_source_is_registered_with_the_search(): void
    {
        $types = array_map(static fn ($source): string => $source->type(), app(SearchSourceRegistryInterface::class)->indexedSources());

        $this->assertContains(RuleArticleSearchSource::TYPE, $types);
        $this->assertSame('Normas de la asociación', $this->source()->label());
        $this->assertSame('Artículo de las normas', $this->source()->itemLabel());
        $this->assertNull($this->source()->pastLabel());
    }

    public function test_an_article_of_the_version_in_force_is_a_document_for_members(): void
    {
        $id = $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES, 'Estatutos de 2026');

        $document = $this->source()->document(RuleArticleSearchKey::of($id, 'articulo-2'));

        $this->assertInstanceOf(SearchDocumentDTO::class, $document);
        $this->assertSame($id.':articulo-2', $document->id);
        $this->assertSame('Estatutos · Artículo 2. Cuotas', $document->title);
        $this->assertSame('Las cuotas se pagan cada año.', $document->body);
        $this->assertSame('/transparencia/estatutos#articulo-2', $document->url);
        $this->assertSame('Título I. GENERAL', $document->keywords);
        $this->assertSame('Estatutos de 2026', $document->meta);
        $this->assertSame(SearchAudience::Members, $document->audience);
    }

    public function test_an_article_of_the_proposal_opens_the_proposal(): void
    {
        $id = $this->proposed(RuleKind::InternalRules, '2027-04-20', self::STATUTES);

        $document = $this->source()->document(RuleArticleSearchKey::of($id, 'articulo-1'));

        $this->assertInstanceOf(SearchDocumentDTO::class, $document);
        $this->assertSame('Normas de régimen interno (propuesta) · Artículo 1. Nombre', $document->title);
        $this->assertSame('/transparencia/normas-de-regimen-interno?version='.$id.'#articulo-1', $document->url);
        $this->assertSame('Propuesta para la asamblea del 20/04/2027', $document->meta);
    }

    public function test_only_the_version_in_force_and_the_proposal_are_indexed(): void
    {
        $inForce = $this->inForce(RuleKind::Statutes, '2026-05-01', $this->ruleText(2));
        $proposal = $this->proposed(RuleKind::Statutes, '2027-04-20', $this->ruleText(1));
        $draft = $this->draft(RuleKind::Statutes, 1);
        $repealed = $this->repealed(RuleKind::InternalRules, '2020-01-10', '2021-01-10', $this->ruleText(1));

        $ids = array_map(static fn (SearchDocumentDTO $document): string => $document->id, [...$this->source()->documents()]);

        sort($ids);
        $expected = [$inForce.':articulo-1', $inForce.':articulo-2', $proposal.':articulo-1'];
        sort($expected);
        $this->assertSame($expected, $ids);
        $this->assertNull($this->source()->document($draft.':articulo-1'));
        $this->assertNull($this->source()->document($repealed.':articulo-1'));
        $this->assertSame($expected, $this->storedIds());
    }

    public function test_ids_that_are_not_this_sources_are_nothing(): void
    {
        $id = $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES);

        $this->assertNull($this->source()->document('not-a-key'));
        $this->assertNull($this->source()->document('not-a-uuid:articulo-1'));
        $this->assertNull($this->source()->document($id.':'));
        $this->assertNull($this->source()->document($id.':articulo-9'));
        $this->assertSame([], $this->source()->visibleSearchHits(['not-a-key', 'not-a-uuid:articulo-1'], null));
    }

    public function test_a_long_anchor_is_kept_as_a_hash_within_the_stored_id(): void
    {
        $id = $this->inForce(RuleKind::InternalRules, '2026-05-01', self::STATUTES);
        // Longer than any label the parser writes today, but the column allows it
        $anchor = str_repeat('disposicion-', 10).'final';
        RuleArticleModel::query()->whereKey(RuleArticleModel::query()->where('version_id', $id)->where('anchor', 'articulo-1')->value('id'))
            ->update(['anchor' => $anchor]);

        $key = RuleArticleSearchKey::of($id, $anchor);

        $this->assertLessThanOrEqual(SearchDocumentDTO::MAX_ID_LENGTH, strlen($key));
        $this->assertStringStartsWith($id.':~', $key);
        $this->assertSame($key, RuleArticleSearchKey::of(strtoupper($id), $anchor));
        $document = $this->source()->document($key);
        $this->assertInstanceOf(SearchDocumentDTO::class, $document);
        $this->assertSame($key, $document->id);
        $this->assertStringEndsWith('#'.$anchor, $document->url);
        $this->assertSame([$key], $this->source()->visibleSearchHits([$key], $this->member()));
    }

    public function test_the_check_takes_away_an_article_whose_version_was_just_repealed(): void
    {
        $id = $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES);
        $hits = [RuleArticleSearchKey::of($id, 'articulo-1'), RuleArticleSearchKey::of($id, 'articulo-2'), 'not-a-key'];

        $this->assertSame(array_slice($hits, 0, 2), $this->source()->visibleSearchHits($hits, $this->member()));

        // Repealed straight in the table, as if the queued refresh had not run yet
        RuleVersionModel::query()->whereKey($id)
            ->toBase()->update(['status' => 'repealed', 'in_force_kind' => null, 'repealed_on' => '2027-03-01']);

        $this->assertSame([], $this->source()->visibleSearchHits($hits, $this->member()));
    }

    public function test_the_check_takes_away_an_article_no_longer_in_its_version(): void
    {
        $id = $this->proposed(RuleKind::Statutes, '2027-04-20', self::STATUTES);

        app(RuleVersionServiceInterface::class)->update($id, new RuleVersionChangesDTO(
            name: 'Reforma',
            text: "Artículo 1. Nombre.\nSe llama Ejemplo.",
            assemblyOn: new DateTimeImmutable('2027-04-20'),
        ));

        $this->assertSame(
            [RuleArticleSearchKey::of($id, 'articulo-1')],
            $this->source()->visibleSearchHits([RuleArticleSearchKey::of($id, 'articulo-1'), RuleArticleSearchKey::of($id, 'articulo-2')], $this->member()),
        );
    }

    public function test_every_change_of_a_version_refreshes_its_documents(): void
    {
        $service = app(RuleVersionServiceInterface::class);

        // A draft is never indexed
        $old = $this->draft(RuleKind::Statutes, text: self::STATUTES);
        $this->assertSame([], $this->storedIds());

        // In force: its articles
        $service->bringIntoForce($old, new DateTimeImmutable('2026-05-01'));
        $this->assertSame([$old.':articulo-1', $old.':articulo-2'], $this->storedIds());

        // Proposed: added, opening the proposal
        $new = $this->draft(RuleKind::Statutes, text: "Artículo 1. Nombre.\nOtro nombre.\nArtículo 2. Cuotas.\nCuotas.\nArtículo 3. Bajas.\nBajas.");
        $service->propose($new, new DateTimeImmutable('2027-04-20'));
        $this->assertCount(5, $this->storedIds());
        $this->assertStringContainsString('?version='.$new, $this->stored($new.':articulo-3')->url);

        // Its text edited: an article gone, its document too
        $service->update($new, new RuleVersionChangesDTO(name: 'Reforma', text: "Artículo 1. Nombre.\nOtro nombre.\nArtículo 2. Cuotas.\nCuotas nuevas.", assemblyOn: new DateTimeImmutable('2027-04-20')));
        $this->assertNull(SearchDocumentModel::query()->where('source_id', $new.':articulo-3')->first());
        $this->assertSame('Cuotas nuevas.', $this->stored($new.':articulo-2')->body);

        // Withdrawn: gone; proposed again: back
        $service->withdraw($new);
        $this->assertSame([$old.':articulo-1', $old.':articulo-2'], $this->storedIds());
        $service->propose($new, new DateTimeImmutable('2027-04-20'));
        $this->assertCount(4, $this->storedIds());

        // In force: the version it repeals goes, its own documents open the page without a version
        $service->bringIntoForce($new, new DateTimeImmutable('2027-03-01'));
        $this->assertSame([$new.':articulo-1', $new.':articulo-2'], $this->storedIds());
        $this->assertSame('/transparencia/estatutos#articulo-2', $this->stored($new.':articulo-2')->url);

        // Repealed without another one: nothing left
        $service->repeal($new, new DateTimeImmutable('2027-03-05'));
        $this->assertSame([], $this->storedIds());

        // Recorded as repealed: never indexed
        $history = $this->draft(RuleKind::InternalRules, text: self::STATUTES);
        $service->recordAsRepealed($history, new DateTimeImmutable('2019-01-01'), new DateTimeImmutable('2020-01-01'));
        $this->assertSame([], $this->storedIds());

        // A proposal deleted: its documents go with it
        $proposal = $this->proposed(RuleKind::InternalRules, '2027-04-20', self::STATUTES);
        $this->assertCount(2, $this->storedIds());
        $service->delete($proposal);
        $this->assertSame([], $this->storedIds());
    }

    public function test_only_changes_documents_show_of_a_searchable_version_ask_for_a_refresh(): void
    {
        $service = app(RuleVersionServiceInterface::class);
        $inForce = $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES, 'Estatutos de 2026');
        $repealed = $this->repealed(RuleKind::Statutes, '2020-01-10', '2021-01-10', self::STATUTES);
        $draft = $this->draft(RuleKind::InternalRules, text: self::STATUTES);
        $indexer = new RecordingSearchIndexer;
        $this->app->instance(SearchIndexerInterface::class, $indexer);

        // A repealed version's dates corrected, a draft edited, a draft recorded as repealed
        $service->update($repealed, new RuleVersionChangesDTO(name: $this->nameOf($repealed), approvedOn: new DateTimeImmutable('2020-01-11'), repealedOn: new DateTimeImmutable('2021-01-11')));
        $service->update($draft, new RuleVersionChangesDTO(name: 'Otro nombre', text: "Artículo 1. Otro.\nTexto."));
        $service->recordAsRepealed($draft, new DateTimeImmutable('2019-01-01'), new DateTimeImmutable('2020-01-01'));
        // The version in force with its dates corrected only
        $service->update($inForce, new RuleVersionChangesDTO(name: 'Estatutos de 2026', approvedOn: new DateTimeImmutable('2026-05-02')));

        $this->assertSame([], $indexer->calls);

        // Its name is in its documents
        $service->update($inForce, new RuleVersionChangesDTO(name: 'Estatutos vigentes', approvedOn: new DateTimeImmutable('2026-05-02')));

        $this->assertSame([
            ['refresh', RuleArticleSearchSource::TYPE, $inForce.':articulo-1'],
            ['refresh', RuleArticleSearchSource::TYPE, $inForce.':articulo-2'],
        ], $indexer->calls);
    }

    public function test_deleting_a_proposal_forgets_its_documents_and_a_draft_asks_nothing(): void
    {
        $service = app(RuleVersionServiceInterface::class);
        $proposal = $this->proposed(RuleKind::Statutes, '2027-04-20', self::STATUTES);
        $draft = $this->draft(RuleKind::InternalRules, text: self::STATUTES);
        $indexer = new RecordingSearchIndexer;
        $this->app->instance(SearchIndexerInterface::class, $indexer);

        $service->delete($draft);
        $this->assertSame([], $indexer->calls);

        $service->delete($proposal);
        $this->assertSame([
            ['forget', RuleArticleSearchSource::TYPE, $proposal.':articulo-1'],
            ['forget', RuleArticleSearchSource::TYPE, $proposal.':articulo-2'],
        ], $indexer->calls);
    }

    public function test_a_refresh_that_fails_after_the_commit_never_fails_the_change(): void
    {
        $id = $this->draft(RuleKind::Statutes, text: self::STATUTES);
        $this->app->instance(SearchIndexerInterface::class, new class implements SearchIndexerInterface
        {
            public function refresh(string $type, string $sourceId): void
            {
                throw new RuntimeException('Queue down');
            }

            public function forget(string $type, string $sourceId): void
            {
                throw new RuntimeException('Queue down');
            }

            public function sync(?string $type = null): SearchSyncResultDTO
            {
                throw new RuntimeException('Queue down');
            }
        });
        $log = Log::spy();

        app(RuleVersionServiceInterface::class)->propose($id, new DateTimeImmutable('2027-04-20'));

        $this->assertSame('proposed', RuleVersionModel::query()->whereKey($id)->value('status')?->value);
        $log->shouldHaveReceived('warning')->with(
            'The search documents of the rules could not be refreshed',
            ['exception' => RuntimeException::class],
        );
    }

    public function test_the_check_takes_away_a_proposal_withdrawn_or_deleted(): void
    {
        $service = app(RuleVersionServiceInterface::class);
        $withdrawn = $this->proposed(RuleKind::Statutes, '2027-04-20', self::STATUTES);
        $deleted = $this->proposed(RuleKind::InternalRules, '2027-04-20', self::STATUTES);
        $hits = [RuleArticleSearchKey::of($withdrawn, 'articulo-1'), RuleArticleSearchKey::of($deleted, 'articulo-1')];
        $this->assertSame($hits, $this->source()->visibleSearchHits($hits, $this->member()));

        $service->withdraw($withdrawn);
        $service->delete($deleted);

        $this->assertSame([], $this->source()->visibleSearchHits($hits, $this->member()));
    }

    public function test_the_version_in_force_of_public_rules_is_a_document_for_everybody_and_its_proposal_is_not(): void
    {
        $inForce = $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES);
        $proposal = $this->proposed(RuleKind::Statutes, '2027-04-20', self::STATUTES);
        $other = $this->inForce(RuleKind::InternalRules, '2026-05-01', self::STATUTES);
        $this->assertSame([SearchAudience::Members->value], $this->storedAudiences($inForce));

        $this->publish(PortalBlock::Statutes);

        // Stored again with the settings, without waiting for anything
        $this->assertSame([SearchAudience::Public->value], $this->storedAudiences($inForce));
        $this->assertSame([SearchAudience::Members->value], $this->storedAudiences($proposal));
        $this->assertSame([SearchAudience::Members->value], $this->storedAudiences($other));

        $this->publish();

        $this->assertSame([SearchAudience::Members->value], $this->storedAudiences($inForce));
    }

    public function test_a_version_that_comes_into_force_in_public_rules_is_found_by_everybody(): void
    {
        $this->publish(PortalBlock::Statutes);
        $id = $this->proposed(RuleKind::Statutes, '2027-02-20', self::STATUTES);
        $this->assertSame([SearchAudience::Members->value], $this->storedAudiences($id));

        app(RuleVersionServiceInterface::class)->bringIntoForce($id, new DateTimeImmutable('2027-02-20'));

        $this->assertSame([SearchAudience::Public->value], $this->storedAudiences($id));
    }

    /**
     * Whatever is stored, the check leaves to whoever is not a member only what they read now
     */
    public function test_the_check_asks_who_is_searching(): void
    {
        $inForce = $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES);
        $proposal = $this->proposed(RuleKind::Statutes, '2027-04-20', self::STATUTES);
        $other = $this->inForce(RuleKind::InternalRules, '2026-05-01', self::STATUTES);
        $hits = array_map(static fn (string $id): string => $id.':articulo-1', [$inForce, $proposal, $other]);
        $member = $this->member();
        $account = UserModel::factory()->create();

        $this->publish(PortalBlock::Statutes);
        $this->assertSame([$hits[0]], $this->source()->visibleSearchHits($hits, null));
        $this->assertSame([$hits[0]], $this->source()->visibleSearchHits($hits, $account));
        $this->assertSame($hits, $this->source()->visibleSearchHits($hits, $member));

        $this->publish();
        $this->assertSame([], $this->source()->visibleSearchHits($hits, null));
        $this->assertSame([], $this->source()->visibleSearchHits($hits, $account));
        $this->assertSame($hits, $this->source()->visibleSearchHits($hits, $member));
    }

    public function test_only_who_sees_the_rules_stores_the_documents_again(): void
    {
        $indexer = new RecordingSearchIndexer;
        $this->app->instance(SearchIndexerInterface::class, $indexer);
        $settings = app(PortalSettingsInterface::class);
        // The other blocks have documents of their own, stored again when who sees them changes
        $ofTheRules = static fn (): array => array_values(array_filter($indexer->calls, static fn (array $call): bool => $call[1] === RuleArticleSearchSource::TYPE));

        $settings->save(new PortalSettingsDTO(introduction: 'Hola', public: [PortalBlock::Board]));
        $this->assertSame([], $ofTheRules());

        $settings->save(new PortalSettingsDTO(introduction: 'Hola', public: [PortalBlock::Board, PortalBlock::InternalRules]));
        $this->assertSame([['sync', RuleArticleSearchSource::TYPE, '']], $ofTheRules());
    }

    /**
     * Otherwise what is stored would go on counting for a visitor until the nightly sync
     */
    public function test_when_they_cannot_be_stored_again_at_once_each_document_is_asked_for_through_the_queue(): void
    {
        $inForce = $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES);
        $proposal = $this->proposed(RuleKind::InternalRules, '2027-04-20', "Artículo 1. Nombre.\nTexto.");
        $this->draft(RuleKind::InternalRules, text: self::STATUTES);
        $indexer = new RecordingSearchIndexer;
        $indexer->syncError = 'Source down';
        $this->app->instance(SearchIndexerInterface::class, $indexer);

        $this->publish(PortalBlock::Statutes);

        $this->assertSame(['sync', RuleArticleSearchSource::TYPE, ''], array_shift($indexer->calls));
        $this->assertEqualsCanonicalizing([
            ['refresh', RuleArticleSearchSource::TYPE, $inForce.':articulo-1'],
            ['refresh', RuleArticleSearchSource::TYPE, $inForce.':articulo-2'],
            ['refresh', RuleArticleSearchSource::TYPE, $proposal.':articulo-1'],
        ], $indexer->calls);
    }

    private function publish(PortalBlock ...$blocks): void
    {
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(public: array_values($blocks)));
    }

    /**
     * @return list<string> the audiences of a version's documents
     *
     * @phpstan-impure
     */
    private function storedAudiences(string $versionId): array
    {
        return array_values(array_unique(SearchDocumentModel::query()
            ->where('type', RuleArticleSearchSource::TYPE)
            ->where('source_id', 'like', $versionId.':%')
            ->get()
            ->map(static fn (SearchDocumentModel $row): string => $row->audience)
            ->all()));
    }

    private function nameOf(string $versionId): string
    {
        return (string) RuleVersionModel::query()->whereKey($versionId)->value('name');
    }

    private function source(): RuleArticleSearchSource
    {
        return app(RuleArticleSearchSource::class);
    }

    /**
     * @return list<string>
     *
     * @phpstan-impure
     */
    private function storedIds(): array
    {
        $ids = array_values(array_map(strval(...), SearchDocumentModel::query()->where('type', RuleArticleSearchSource::TYPE)->pluck('source_id')->all()));
        sort($ids);

        return $ids;
    }

    private function stored(string $sourceId): SearchDocumentModel
    {
        $document = SearchDocumentModel::query()->where('type', RuleArticleSearchSource::TYPE)->where('source_id', $sourceId)->first();
        $this->assertInstanceOf(SearchDocumentModel::class, $document);

        return $document;
    }
}
