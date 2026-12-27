<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Application\Search\DTOs\SearchDocumentDTO;
use App\Application\Search\Services\SearchIndexerInterface;
use App\Application\Search\Services\SearchSourceRegistryInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Search\Enums\SearchAudience;
use App\Infrastructure\Search\Index\NullSearchIndexWriter;
use App\Infrastructure\Search\Index\SearchIndexWriterInterface;
use App\Infrastructure\Search\Persistence\Eloquent\Models\SearchDocumentModel;
use DateTimeImmutable;
use Modules\Transparency\Application\DTOs\DocumentTypeDataDTO;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\DocumentTypeServiceInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Infrastructure\Search\DocumentSearchSource;
use Modules\Transparency\Tests\Support\BuildsDocumentTypes;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\Tests\Support\LooksAsReaders;
use Modules\Transparency\Tests\Support\RecordingSearchIndexer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * What the published documents offer the site search: what the page says of each, never what is in
 * its file, for whoever reads the documents when searching.
 */
final class DocumentSearchIndexTest extends ModuleTestCase
{
    use BuildsDocumentTypes;
    use CreatesTransparencyDocuments;
    use LooksAsReaders;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(new DateTimeImmutable('2027-01-05 12:00:00'));
        // Only the stored documents, never a real engine
        $this->app->instance(SearchIndexWriterInterface::class, new NullSearchIndexWriter);
    }

    public function test_the_source_is_registered_with_the_search(): void
    {
        $types = array_map(static fn ($source): string => $source->type(), app(SearchSourceRegistryInterface::class)->indexedSources());

        $this->assertContains(DocumentSearchSource::TYPE, $types);
        $this->assertSame('Documentos', $this->source()->label());
        $this->assertSame('Documento', $this->source()->itemLabel());
        $this->assertNull($this->source()->pastLabel());
    }

    public function test_a_published_document_is_one_for_members_and_says_nothing_of_its_file(): void
    {
        $minutes = $this->document(['title' => 'Asamblea de marzo', 'description' => 'Con las cuentas aprobadas.'], contents: "%PDF-1.4\nSecret name\n%%EOF\n");

        $document = $this->source()->document($minutes->id);

        $this->assertInstanceOf(SearchDocumentDTO::class, $document);
        $this->assertSame($minutes->id, $document->id);
        $this->assertSame('Asamblea de marzo', $document->title);
        $this->assertSame('Acta de asamblea de 2026. Con las cuentas aprobadas.', $document->body);
        $this->assertSame('Acta de asamblea', $document->meta);
        $this->assertStringContainsString('Actas', (string) $document->keywords);
        $this->assertSame('/transparencia/documentos?buscar=Asamblea%20de%20marzo&tipo=minutes&anio=2026#transparency-document-'.$minutes->id, $document->url);
        $this->assertSame(SearchAudience::Members, $document->audience);
        $this->assertNull($document->startsAt);
        $this->assertSame('2026-03-15', $this->dayOf($document->publishedAt));
        $this->assertStringNotContainsString('Secret name', serialize($document));
        $this->assertStringNotContainsString($minutes->file_path, serialize($document));
    }

    public function test_one_of_a_fiscal_year_goes_by_it(): void
    {
        $accounts = $this->document(['title' => 'Cuentas', 'type' => DocumentType::AnnualAccounts->value, 'document_date' => '2027-01-02', 'fiscal_year' => 2026]);

        $document = $this->source()->document($accounts->id);

        $this->assertSame('Cuentas anuales del ejercicio 2026.', $document?->body);
        $this->assertSame('/transparencia/documentos?buscar=Cuentas&tipo=annual_accounts&anio=2026#transparency-document-'.$accounts->id, $document->url);
    }

    public function test_its_address_finds_it_whatever_its_title(): void
    {
        $this->document(['title' => 'Otra acta']);
        $long = $this->document(['title' => 'Acta «extraordinaria» nº 3/2026 & anexos: '.str_repeat('página ', 20)]);

        $url = $this->source()->document($long->id)?->url;

        $this->assertIsString($url);
        $this->actingAs($this->member())->get($url)->assertOk()->assertInertia(static fn ($page) => $page
            ->where('documents.total', 1)
            ->where('documents.years.0.documents.0.id', $long->id));
    }

    /** The search tells its results apart by their address */
    public function test_two_alike_have_an_address_each(): void
    {
        $urls = array_map(
            fn (): ?string => $this->source()->document($this->document()->id)?->url,
            range(1, 2),
        );

        $this->assertCount(2, array_unique(array_filter($urls)));
    }

    public function test_drafts_are_not_stored_nor_found(): void
    {
        $published = $this->document();
        $draft = $this->document(['status' => DocumentStatus::Draft->value]);

        $this->assertSame([$published->id], $this->storedIds());
        $this->assertSame([$published->id], array_map(static fn (SearchDocumentDTO $document): string => $document->id, [...$this->source()->documents()]));
        $this->assertNull($this->source()->document($draft->id));
        $this->assertNull($this->source()->document('not-a-uuid'));
        $this->assertSame([$published->id], $this->source()->visibleSearchHits([$draft->id, 'not-a-uuid', $published->id], $this->member()));
    }

    public function test_the_check_takes_away_one_no_longer_published_whatever_is_stored(): void
    {
        $draft = $this->document();
        $deleted = $this->document();
        $member = $this->member();
        $this->app->instance(SearchIndexerInterface::class, new RecordingSearchIndexer);

        $draft->update(['status' => DocumentStatus::Draft->value]);
        $deleted->delete();

        $this->assertCount(2, $this->storedIds());
        $this->assertSame([], $this->source()->visibleSearchHits([$draft->id, $deleted->id], $member));
    }

    #[DataProvider('outsiders')]
    public function test_nobody_but_a_member_finds_any(string $who): void
    {
        $document = $this->document();
        // Asking for them to be public changes nothing: the block does not admit it
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(public: [PortalBlock::Documents]));

        $this->assertSame(SearchAudience::Members->value, SearchDocumentModel::query()->where('source_id', $document->id)->sole()->audience);
        // Before the source is built, or it would keep a membership check that still works
        $person = $this->lookAs($who);
        $this->assertSame([], $this->source()->visibleSearchHits([$document->id], $person));
    }

    public function test_hidden_not_even_a_member_does(): void
    {
        $document = $this->document();
        $member = $this->member();

        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(hidden: [PortalBlock::Documents]));
        $this->assertSame([], $this->storedIds());
        $this->assertSame([], $this->source()->visibleSearchHits([$document->id], $member));

        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO);
        $this->assertSame([$document->id], $this->storedIds());
        $this->assertSame([$document->id], $this->source()->visibleSearchHits([$document->id], $member));
    }

    public function test_every_change_of_a_document_refreshes_it(): void
    {
        $document = $this->document(['description' => 'Asistió Fulano.']);

        $document->update(['title' => 'Otro título', 'description' => null]);
        $stored = SearchDocumentModel::query()->where('source_id', $document->id)->sole();
        $this->assertSame('Otro título', $stored->title);
        $this->assertSame('Acta de asamblea de 2026.', $stored->body);

        $document->update(['status' => DocumentStatus::Draft->value]);
        $this->assertSame([], $this->storedIds());

        $document->update(['status' => DocumentStatus::Published->value]);
        $this->assertSame([$document->id], $this->storedIds());

        $document->delete();
        $this->assertSame([], $this->storedIds());
    }

    public function test_a_type_with_another_name_refreshes_its_documents_alone(): void
    {
        $key = $this->ownType('Acta de reunión', 'Actas de reuniones');
        $own = $this->document(['type' => $key]);
        $minutes = $this->document();
        $service = app(DocumentTypeServiceInterface::class);

        $service->update($key, DocumentTypeDataDTO::fromInput('Acta de la junta', 'Actas de la junta', false));
        $this->assertSame('Acta de la junta', SearchDocumentModel::query()->where('source_id', $own->id)->sole()->meta);

        $service->update(DocumentType::Minutes->value, DocumentTypeDataDTO::fromInput('Acta general', 'Actas generales', false));
        $this->assertSame('Acta general', SearchDocumentModel::query()->where('source_id', $minutes->id)->sole()->meta);

        $indexer = new RecordingSearchIndexer;
        $this->app->instance(SearchIndexerInterface::class, $indexer);
        $service->stopUsing($key);
        $this->assertSame([], $indexer->calls);
        $service->update($key, DocumentTypeDataDTO::fromInput('Acta de grupo', 'Actas de grupo', false));
        $this->assertSame([['refresh', DocumentSearchSource::TYPE, $own->id]], $indexer->calls);
    }

    private function dayOf(?DateTimeImmutable $instant): ?string
    {
        return $instant instanceof DateTimeImmutable ? app(TimezoneServiceInterface::class)->toDisplay($instant)->format('Y-m-d') : null;
    }

    private function source(): DocumentSearchSource
    {
        return app(DocumentSearchSource::class);
    }

    /**
     * @return list<string>
     *
     * @phpstan-impure
     */
    private function storedIds(): array
    {
        return array_values(array_map(strval(...), SearchDocumentModel::query()->where('type', DocumentSearchSource::TYPE)->pluck('source_id')->all()));
    }
}
