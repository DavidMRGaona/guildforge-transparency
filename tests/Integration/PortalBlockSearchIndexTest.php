<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Application\Association\Fees\DTOs\CurrentFeeDTO;
use App\Application\Authorization\Services\AssociationMemberCountInterface;
use App\Application\Search\DTOs\SearchDocumentDTO;
use App\Application\Search\Services\SearchIndexerInterface;
use App\Application\Search\Services\SearchSourceRegistryInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Domain\Association\Fees\FeePeriod;
use App\Domain\Authorization\Enums\AssociationMemberCountSource;
use App\Domain\Search\Enums\SearchAudience;
use App\Infrastructure\Search\Index\NullSearchIndexWriter;
use App\Infrastructure\Search\Index\SearchIndexWriterInterface;
use App\Infrastructure\Search\Persistence\Eloquent\Models\SearchDocumentModel;
use DateTimeImmutable;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;
use Modules\Transparency\Infrastructure\Search\PortalBlockSearchSource;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use Modules\Transparency\Tests\Support\CreatesGrants;
use Modules\Transparency\Tests\Support\LooksAsReaders;
use Modules\Transparency\Tests\Support\RecordingSearchIndexer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Association\Fees\FakesFeeSchedule;
use Tests\Support\Authorization\FakeAssociationMemberCount;
use Tests\Support\Modules\ModuleTestCase;

/**
 * What the blocks about the association offer the site search: one result each, for whoever reads the
 * block when searching, and without names of the board, figures nor amounts.
 */
final class PortalBlockSearchIndexTest extends ModuleTestCase
{
    use CreatesBoardMembers;
    use CreatesGrants;
    use FakesFeeSchedule;
    use LooksAsReaders;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    /** Every block it offers */
    private const array ALL = ['association', 'board', 'member_count', 'fees', 'grants'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(new DateTimeImmutable('2027-01-05 12:00:00'));
        // Only the stored documents, never a real engine
        $this->app->instance(SearchIndexWriterInterface::class, new NullSearchIndexWriter);
        $this->app->instance(AssociationMemberCountInterface::class, FakeAssociationMemberCount::counted(8731, AssociationMemberCountSource::Register));
        $this->fakeFeeSchedule([new CurrentFeeDTO('Cuota ordinaria', 4321, 'EUR', FeePeriod::CalendarYear)]);
        $this->withFacts();
        $this->boardMember('Presidencia', 'Ana Ejemplo');
        $this->boardMember('Tesorería', 'Luis Ejemplo', ['sort' => 1]);
        $this->boardMember('Vocalía de rol', 'Eva Ejemplo', ['ends_on' => '2026-01-01']);
        $this->grant('Ayuntamiento de Ejemplo', 2025, 987654);
    }

    public function test_the_source_is_registered_with_the_search(): void
    {
        $types = array_map(static fn ($source): string => $source->type(), app(SearchSourceRegistryInterface::class)->indexedSources());

        $this->assertContains(PortalBlockSearchSource::TYPE, $types);
        $this->assertSame('Portal de transparencia', $this->source()->label());
        $this->assertSame('Transparencia', $this->source()->itemLabel());
        $this->assertNull($this->source()->pastLabel());
    }

    public function test_each_block_opens_the_portal_at_its_place(): void
    {
        $documents = [];

        foreach ($this->source()->documents() as $document) {
            $documents[$document->id] = [$document->title, $document->url];
        }

        $this->assertSame([
            'association' => ['Datos de la asociación', '/transparencia#transparency-association-title'],
            'board' => ['Junta directiva', '/transparencia#transparency-board-title'],
            'member_count' => ['Número de socios', '/transparencia#transparency-member-count'],
            'fees' => ['Cuotas', '/transparencia#transparency-fees'],
            'grants' => ['Subvenciones y ayudas públicas', '/transparencia#transparency-grants-title'],
        ], $documents);
        // An address each, by which the search tells its results apart, and the page has them all
        $this->assertCount(5, array_unique(array_column($documents, 1)));
        $components = implode('', array_map(
            static fn (string $file): string => (string) file_get_contents($file),
            glob(dirname(__DIR__, 2).'/resources/js/components/*.vue') ?: [],
        ));

        foreach ($documents as [, $url]) {
            $this->assertStringContainsString('id="'.substr((string) strstr($url, '#'), 1).'"', $components);
        }
    }

    public function test_what_each_one_is_found_by(): void
    {
        $this->assertStringContainsString('CIF: G12345678', $this->textOf('association'));
        $this->assertStringContainsString('Domicilio social: Calle Inventada, 3', $this->textOf('association'));
        $this->assertStringContainsString('Fines: Jugar según los estatutos.', $this->textOf('association'));
        $this->assertSame('Quién ocupa cada cargo de la junta directiva: Presidencia · Tesorería.', $this->textOf('board'));
        $this->assertSame('2025: Ayuntamiento de Ejemplo, Programa de ayudas al asociacionismo', $this->textOf('grants'));
    }

    public function test_names_of_the_board_figures_and_amounts_are_never_stored(): void
    {
        app(PortalSettingsInterface::class)->save($this->settings(public: PortalBlockSearchSource::BLOCKS));

        $stored = (string) json_encode(SearchDocumentModel::query()->where('type', PortalBlockSearchSource::TYPE)->get(['title', 'body', 'keywords', 'meta', 'url'])->all(), JSON_UNESCAPED_UNICODE);

        $this->assertCount(5, $this->storedIds());

        foreach (['Ana', 'Luis', 'Eva', '8731', '4321', '43,21', '987654', '9876'] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }
    }

    #[DataProvider('outsiders')]
    public function test_whoever_is_not_a_member_finds_only_the_public_ones(string $who): void
    {
        app(PortalSettingsInterface::class)->save($this->settings(hidden: [PortalBlock::Grants], public: [PortalBlock::Fees, PortalBlock::Association]));
        // Before the source is built, or it would keep a membership check that still works
        $person = $this->lookAs($who);

        $this->assertSame(['association', 'fees'], $this->source()->visibleSearchHits(self::ALL, $person));
    }

    #[DataProvider('outsiders')]
    public function test_with_nothing_public_they_find_none(string $who): void
    {
        $person = $this->lookAs($who);

        $this->assertSame([], $this->source()->visibleSearchHits(self::ALL, $person));
    }

    public function test_a_member_finds_every_one_but_the_hidden(): void
    {
        $member = $this->member();
        $this->assertSame(self::ALL, $this->source()->visibleSearchHits(self::ALL, $member));

        app(PortalSettingsInterface::class)->save($this->settings(hidden: [PortalBlock::Board, PortalBlock::Fees], public: [PortalBlock::Grants]));

        $this->assertSame(['association', 'member_count', 'grants'], $this->source()->visibleSearchHits(self::ALL, $member));
        $this->assertSame([
            'association' => SearchAudience::Members->value,
            'grants' => SearchAudience::Public->value,
            'member_count' => SearchAudience::Members->value,
        ], $this->storedAudiences());

        // Closed again: at once, without waiting for the queue
        app(PortalSettingsInterface::class)->save($this->settings());
        $this->assertSame([SearchAudience::Members->value], array_values(array_unique($this->storedAudiences())));
    }

    public function test_a_block_with_nothing_to_show_is_not_found(): void
    {
        $member = $this->member();
        $this->travelTo(new DateTimeImmutable('2020-01-05 12:00:00'));
        $this->grantsGone();
        $this->withoutFeeSchedule();
        $this->app->instance(AssociationMemberCountInterface::class, FakeAssociationMemberCount::notConfigured());

        $this->assertSame(['association'], $this->source()->visibleSearchHits(self::ALL, $member));
        // Nor stored: the counts of the search would tell of them
        $this->assertSame(['association'], array_map(static fn (SearchDocumentDTO $document): string => $document->id, [...$this->source()->documents()]));
    }

    public function test_anything_else_is_not_its_own(): void
    {
        foreach (['requests', 'documents', 'statutes', 'introduction', 'nothing', ''] as $id) {
            $this->assertNull($this->source()->document($id));
        }

        $this->assertSame([], $this->source()->visibleSearchHits(['requests', 'documents', 'nothing'], $this->member()));
    }

    public function test_changes_refresh_their_block(): void
    {
        $entry = $this->boardMember('Secretaría', 'Noa Ejemplo', ['sort' => 2]);
        $this->assertStringContainsString('Secretaría', $this->storedText('board'));
        $entry->delete();
        $this->assertStringNotContainsString('Secretaría', $this->storedText('board'));

        $grant = $this->grant('Diputación de Ejemplo', 2026, 1000);
        $grant->update(['purpose' => 'Jornadas']);
        $this->assertStringContainsString('2026: Diputación de Ejemplo, Jornadas', $this->storedText('grants'));

        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(purposes: 'Pintar miniaturas.'));
        $this->assertStringContainsString('Pintar miniaturas.', $this->storedText('association'));

        app(SettingsServiceInterface::class)->set('legal_entity_address', 'Plaza Nueva, 9');
        $this->app->terminate();
        $this->assertStringContainsString('Plaza Nueva, 9', $this->storedText('association'));
    }

    public function test_a_change_does_not_wait_for_the_queue_unless_it_has_to(): void
    {
        $indexer = new RecordingSearchIndexer;
        $this->app->instance(SearchIndexerInterface::class, $indexer);

        $this->grant('Diputación de Ejemplo', 2026, 1000);
        $this->assertSame([['sync', PortalBlockSearchSource::TYPE, '']], $indexer->calls);

        $indexer->calls = [];
        $indexer->syncError = 'Source down';
        $this->boardMember('Secretaría', 'Noa Ejemplo');
        $this->assertSame([
            ['sync', PortalBlockSearchSource::TYPE, ''],
            ['refresh', PortalBlockSearchSource::TYPE, 'board'],
        ], $indexer->calls);
    }

    private function withFacts(): void
    {
        $site = app(SettingsServiceInterface::class);
        $site->set('legal_entity_cif', 'G12345678');
        $site->set('legal_entity_address', 'Calle Inventada, 3');
        app(PortalSettingsInterface::class)->save($this->settings());
    }

    /**
     * @param  list<PortalBlock>  $hidden
     * @param  list<PortalBlock>  $public
     */
    private function settings(array $hidden = [], array $public = []): PortalSettingsDTO
    {
        return new PortalSettingsDTO(purposes: 'Jugar según [los estatutos](/transparencia/estatutos).', hidden: $hidden, public: $public);
    }

    private function grantsGone(): void
    {
        GrantModel::query()->update(['source_withdrawn_at' => now()]);
    }

    private function source(): PortalBlockSearchSource
    {
        return app(PortalBlockSearchSource::class);
    }

    private function textOf(string $block): string
    {
        $document = $this->source()->document($block);
        $this->assertInstanceOf(SearchDocumentDTO::class, $document);

        return $document->body;
    }

    /** @phpstan-impure */
    private function storedText(string $block): string
    {
        return SearchDocumentModel::query()->where('type', PortalBlockSearchSource::TYPE)->where('source_id', $block)->sole()->body;
    }

    /**
     * @return list<string>
     *
     * @phpstan-impure
     */
    private function storedIds(): array
    {
        return array_keys($this->storedAudiences());
    }

    /**
     * @return array<string, string>
     *
     * @phpstan-impure
     */
    private function storedAudiences(): array
    {
        $audiences = [];

        foreach (SearchDocumentModel::query()->where('type', PortalBlockSearchSource::TYPE)->orderBy('source_id')->get() as $row) {
            $audiences[(string) $row->source_id] = $row->audience;
        }

        return $audiences;
    }
}
