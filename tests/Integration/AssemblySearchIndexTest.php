<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Application\Search\DTOs\SearchDocumentDTO;
use App\Application\Search\Services\SearchIndexerInterface;
use App\Application\Search\Services\SearchSourceRegistryInterface;
use App\Domain\Search\Enums\SearchAudience;
use App\Infrastructure\Search\Index\NullSearchIndexWriter;
use App\Infrastructure\Search\Index\SearchIndexWriterInterface;
use App\Infrastructure\Search\Persistence\Eloquent\Models\SearchDocumentModel;
use DateTimeImmutable;
use DateTimeZone;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Infrastructure\Search\AssemblySearchSource;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\LooksAsReaders;
use Modules\Transparency\Tests\Support\RecordingSearchIndexer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * What the assemblies offer the site search: the ones the portal shows and no other, each found by
 * whoever reads its block when searching.
 */
final class AssemblySearchIndexTest extends ModuleTestCase
{
    use CreatesAssemblies;
    use LooksAsReaders;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private const string ID = '019423aa-0000-7000-8000-000000000001';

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

        $this->assertContains(AssemblySearchSource::TYPE, $types);
        $this->assertSame('Asambleas', $this->source()->label());
        $this->assertSame('Asamblea', $this->source()->itemLabel());
        $this->assertSame('Celebrada', $this->source()->pastLabel());
    }

    public function test_a_called_assembly_is_a_document_for_members(): void
    {
        $assembly = $this->assembly([
            'held_at' => '2027-01-09 10:30:00',
            'second_call_at' => '2027-01-09 11:30:00',
            'online_url' => 'https://meet.example.org/secret-room',
        ]);

        $document = $this->source()->document($assembly->id);

        $this->assertInstanceOf(SearchDocumentDTO::class, $document);
        $this->assertSame($assembly->id, $document->id);
        $this->assertSame('Asamblea general ordinaria del 9 de enero de 2027', $document->title);
        $this->assertSame('Convocatoria de la próxima asamblea. Orden del día: Lectura y aprobación del acta anterior · Cuentas del ejercicio.', $document->body);
        $this->assertSame('/transparencia#transparency-assembly-'.$assembly->id, $document->url);
        $this->assertSame('Local social', $document->meta);
        $this->assertSame(SearchAudience::Members, $document->audience);
        $this->assertFalse($document->finished);
        $this->assertStringStartsWith('Asamblea 2027, próxima asamblea', (string) $document->keywords);
        $this->assertStringContainsString('convocatoria', (string) $document->keywords);
        $this->assertStringContainsString('orden del día', (string) $document->keywords);
        $this->assertEquals($assembly->held_at->toDateTimeImmutable(), $document->startsAt);
        // Shown in the portal until the day of its last call ends, so not over until then
        $this->assertSame('2027-01-10 00:00', $this->inTheSitesZone($document->endsAt));
        // How to get into the meeting is for the page alone
        $this->assertStringNotContainsString('meet.example.org', serialize($document));
    }

    public function test_an_assembly_only_online_says_so_and_not_its_link(): void
    {
        $assembly = $this->assembly(['held_at' => '2027-01-09 10:30:00', 'place' => null, 'online_url' => 'https://meet.example.org/secret-room']);

        $this->assertSame('En línea', $this->source()->document($assembly->id)?->meta);
        $this->assertSame([], SearchDocumentModel::query()->get()->filter(
            static fn (SearchDocumentModel $row): bool => str_contains((string) json_encode($row->getAttributes()), 'meet.example.org'),
        )->all());
    }

    public function test_a_held_assembly_is_a_past_document(): void
    {
        $assembly = $this->assembly(['kind' => AssemblyKind::Extraordinary->value, 'held_at' => '2026-06-20 18:00:00', 'status' => AssemblyStatus::Held->value]);

        $document = $this->source()->document($assembly->id);

        $this->assertInstanceOf(SearchDocumentDTO::class, $document);
        $this->assertSame('Asamblea general extraordinaria del 20 de junio de 2026', $document->title);
        $this->assertTrue($document->finished);
        $this->assertStringStartsWith('Asamblea celebrada. Orden del día: Lectura', $document->body);
        $this->assertStringNotContainsString('próxima asamblea', (string) $document->keywords);
        $this->assertStringStartsWith('Asamblea 2026, asamblea celebrada', (string) $document->keywords);
    }

    public function test_its_text_reads_well_without_an_agenda_and_with_full_stops_in_it(): void
    {
        $without = $this->assembly(['held_at' => '2027-01-09 10:30:00', 'agenda' => []]);
        $dotted = $this->assembly(['held_at' => '2027-01-09 12:30:00', 'agenda' => ['Cuentas.', 'Ruegos y preguntas.']]);

        $this->assertSame('Convocatoria de la próxima asamblea.', $this->source()->document($without->id)?->body);
        $this->assertSame('Convocatoria de la próxima asamblea. Orden del día: Cuentas · Ruegos y preguntas.', $this->source()->document($dotted->id)?->body);
    }

    public function test_only_what_the_portal_may_show_is_indexed(): void
    {
        $next = $this->assembly(['held_at' => '2027-01-09 10:30:00']);
        $held = $this->assembly(['held_at' => '2026-01-10 10:30:00', 'status' => AssemblyStatus::Held->value]);
        $cancelled = $this->assembly(['held_at' => '2027-01-20 10:30:00', 'status' => AssemblyStatus::Cancelled->value]);
        $unmarked = $this->assembly(['held_at' => '2026-12-01 10:30:00']);

        $ids = array_map(static fn (SearchDocumentDTO $document): string => $document->id, [...$this->source()->documents()]);

        $this->assertEqualsCanonicalizing([$next->id, $held->id], $ids);
        $this->assertEqualsCanonicalizing([$next->id, $held->id], $this->storedIds());
        $this->assertNull($this->source()->document($cancelled->id));
        $this->assertNull($this->source()->document($unmarked->id));
        $this->assertNull($this->source()->document('not-a-uuid'));
        $this->assertNull($this->source()->document(self::ID));
        $this->assertSame([], $this->source()->visibleSearchHits(['not-a-uuid', self::ID], $this->member()));
    }

    public function test_an_assembly_already_started_is_found_until_the_day_of_its_last_call_ends(): void
    {
        $assembly = $this->assembly(['held_at' => '2027-01-09 22:30:00', 'second_call_at' => '2027-01-10 10:30:00']);
        $member = $this->member();

        $this->travelTo(new DateTimeImmutable('2027-01-10 20:00:00'));
        $this->assertSame([$assembly->id], $this->source()->visibleSearchHits([$assembly->id], $member));

        $this->travelTo(new DateTimeImmutable('2027-01-11 12:00:00'));
        // The stored document has not been refreshed, and nobody finds it all the same
        $this->assertSame([$assembly->id], $this->storedIds());
        $this->assertSame([], $this->source()->visibleSearchHits([$assembly->id], $member));
    }

    /**
     * The portal shows the assemblies of the next day with one, so a later one waits its turn
     */
    public function test_the_check_keeps_only_the_next_ones(): void
    {
        $next = $this->assembly(['held_at' => '2027-01-09 10:30:00']);
        $after = $this->assembly(['held_at' => '2027-01-09 12:30:00', 'kind' => AssemblyKind::Extraordinary->value]);
        $later = $this->assembly(['held_at' => '2027-03-09 10:30:00']);
        $hits = [$later->id, $next->id, $after->id];

        // Nor is the later one stored: the counts of the search would tell that there is one more
        $this->assertEqualsCanonicalizing([$next->id, $after->id], $this->storedIds());
        $this->assertNull($this->source()->document($later->id));
        $this->assertSame([$next->id, $after->id], $this->source()->visibleSearchHits($hits, $this->member()));

        $this->travelTo(new DateTimeImmutable('2027-01-10 12:00:00'));
        $this->assertSame([$later->id], $this->source()->visibleSearchHits($hits, $this->member()));
    }

    public function test_the_check_follows_the_status_whatever_is_stored(): void
    {
        $called = $this->assembly(['held_at' => '2027-01-09 10:30:00']);
        $held = $this->assembly(['held_at' => '2026-01-10 10:30:00', 'status' => AssemblyStatus::Held->value]);
        $member = $this->member();
        $this->app->instance(SearchIndexerInterface::class, new RecordingSearchIndexer);

        $called->update(['status' => AssemblyStatus::Cancelled->value]);
        $held->delete();

        $this->assertCount(2, $this->storedIds());
        $this->assertSame([], $this->source()->visibleSearchHits([$called->id, $held->id], $member));
    }

    #[DataProvider('outsiders')]
    public function test_nobody_but_a_member_finds_any(string $who): void
    {
        $next = $this->assembly(['held_at' => '2027-01-09 10:30:00']);
        $held = $this->assembly(['held_at' => '2026-01-10 10:30:00', 'status' => AssemblyStatus::Held->value]);
        // Asking for them to be public changes nothing: neither block admits it
        $this->save(public: [PortalBlock::Assembly, PortalBlock::HeldAssemblies]);

        $this->assertSame([SearchAudience::Members->value], $this->storedAudiences());
        // Before the source is built, or it would keep a membership check that still works
        $person = $this->lookAs($who);
        $this->assertSame([], $this->source()->visibleSearchHits([$next->id, $held->id], $person));
    }

    public function test_each_block_hidden_takes_its_own_away_from_the_members_too(): void
    {
        $next = $this->assembly(['held_at' => '2027-01-09 10:30:00']);
        $held = $this->assembly(['held_at' => '2026-01-10 10:30:00', 'status' => AssemblyStatus::Held->value]);
        $member = $this->member();
        $hits = [$next->id, $held->id];
        $this->assertSame($hits, $this->source()->visibleSearchHits($hits, $member));

        $this->save(hidden: [PortalBlock::Assembly]);
        $this->assertSame([$held->id], $this->source()->visibleSearchHits($hits, $member));
        $this->assertSame([$held->id], $this->storedIds());

        $this->save(hidden: [PortalBlock::HeldAssemblies]);
        $this->assertSame([$next->id], $this->source()->visibleSearchHits($hits, $member));
        $this->assertSame([$next->id], $this->storedIds());

        $this->save();
        $this->assertSame($hits, $this->source()->visibleSearchHits($hits, $member));
        $this->assertEqualsCanonicalizing($hits, $this->storedIds());
    }

    public function test_every_change_of_an_assembly_refreshes_its_document(): void
    {
        $assembly = $this->assembly(['held_at' => '2027-01-09 10:30:00']);

        $assembly->update(['held_at' => '2027-01-16 10:30:00', 'agenda' => ['Otro punto']]);
        $stored = SearchDocumentModel::query()->where('source_id', $assembly->id)->sole();
        $this->assertSame('Asamblea general ordinaria del 16 de enero de 2027', $stored->title);
        $this->assertSame('Convocatoria de la próxima asamblea. Orden del día: Otro punto.', $stored->body);

        $assembly->update(['status' => AssemblyStatus::Cancelled->value]);
        $this->assertSame([], $this->storedIds());

        $assembly->update(['status' => AssemblyStatus::Called->value]);
        $this->assertSame([$assembly->id], $this->storedIds());

        $assembly->delete();
        $this->assertSame([], $this->storedIds());
    }

    public function test_with_the_next_one_called_off_the_one_after_takes_its_place(): void
    {
        $next = $this->assembly(['held_at' => '2027-01-09 10:30:00']);
        $later = $this->assembly(['held_at' => '2027-03-09 10:30:00']);
        $this->assertSame([$next->id], $this->storedIds());

        $next->update(['status' => AssemblyStatus::Cancelled->value]);
        $this->assertSame([$later->id], $this->storedIds());

        $sooner = $this->assembly(['held_at' => '2027-02-09 10:30:00']);
        $this->assertSame([$sooner->id], $this->storedIds());
    }

    public function test_a_change_documents_do_not_show_asks_for_nothing(): void
    {
        $assembly = $this->assembly(['held_at' => '2027-01-09 10:30:00']);
        $indexer = new RecordingSearchIndexer;
        $this->app->instance(SearchIndexerInterface::class, $indexer);

        $assembly->update(['proposals_until' => '2027-01-06']);
        $this->assertSame([], $indexer->calls);

        $assembly->update(['place' => 'Otra sala']);
        $assembly->delete();
        $this->assertSame([
            ['sync', AssemblySearchSource::TYPE, ''],
            ['sync', AssemblySearchSource::TYPE, ''],
        ], $indexer->calls);
    }

    public function test_when_they_cannot_be_stored_again_at_once_each_one_is_asked_for_through_the_queue(): void
    {
        $gone = $this->assembly(['held_at' => '2027-01-09 10:30:00']);
        $later = $this->assembly(['held_at' => '2027-03-09 10:30:00']);
        $indexer = new RecordingSearchIndexer;
        $indexer->syncError = 'Source down';
        $this->app->instance(SearchIndexerInterface::class, $indexer);

        $gone->update(['status' => AssemblyStatus::Cancelled->value]);

        $this->assertSame(['sync', AssemblySearchSource::TYPE, ''], array_shift($indexer->calls));
        $this->assertEqualsCanonicalizing([
            ['refresh', AssemblySearchSource::TYPE, $gone->id],
            ['refresh', AssemblySearchSource::TYPE, $later->id],
        ], $indexer->calls);
    }

    /**
     * @param  list<PortalBlock>  $hidden
     * @param  list<PortalBlock>  $public
     */
    private function save(array $hidden = [], array $public = []): void
    {
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(hidden: $hidden, public: $public));
    }

    private function inTheSitesZone(?DateTimeImmutable $instant): ?string
    {
        return $instant?->setTimezone(new DateTimeZone('Europe/Madrid'))->format('Y-m-d H:i');
    }

    private function source(): AssemblySearchSource
    {
        return app(AssemblySearchSource::class);
    }

    /**
     * @return list<string>
     *
     * @phpstan-impure
     */
    private function storedIds(): array
    {
        return array_values(array_map(strval(...), SearchDocumentModel::query()->where('type', AssemblySearchSource::TYPE)->pluck('source_id')->all()));
    }

    /**
     * @return list<string>
     */
    private function storedAudiences(): array
    {
        return array_values(array_unique(SearchDocumentModel::query()->where('type', AssemblySearchSource::TYPE)->get()
            ->map(static fn (SearchDocumentModel $row): string => $row->audience)
            ->all()));
    }
}
