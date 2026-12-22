<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Asambleas celebradas» in `/transparencia`: the assemblies marked as held, the latest one apart
 * and the earlier ones by year of the display zone, each with its agenda, its notice and its
 * minutes, only the published ones. Nothing tells that a draft exists.
 */
final class HeldAssembliesPortalTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesAssemblies;
    use CreatesTransparencyDocuments;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private UserModel $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-02-15 12:00:00', 'UTC'));
        $this->member = $this->member();
    }

    public function test_only_assemblies_marked_as_held_are_shown(): void
    {
        $this->assembly(['held_at' => '2026-05-01 16:00:00', 'status' => AssemblyStatus::Cancelled->value]);
        // Past, and nobody has marked it as held yet
        $this->assembly(['held_at' => '2026-06-01 16:00:00']);

        $this->portal(fn (Assert $page): Assert => $page->missing('heldAssemblies')->missing('updates.held_assemblies'));

        $held = $this->held('2026-04-01 16:00:00');

        $this->portal(fn (Assert $page): Assert => $page
            ->where('heldAssemblies.latest.id', $held->id)
            ->where('heldAssemblies.earlier', []));
    }

    public function test_the_latest_one_comes_apart_and_the_earlier_ones_by_year_newest_first(): void
    {
        $old = $this->held('2024-03-10 18:00:00');
        $first = $this->held('2026-03-10 18:00:00');
        $second = $this->held('2026-11-10 18:00:00');
        $latest = $this->held('2027-01-20 18:00:00', ['kind' => AssemblyKind::Extraordinary->value]);

        $this->portal(fn (Assert $page): Assert => $page
            ->where('heldAssemblies.latest.id', $latest->id)
            ->where('heldAssemblies.latest.title', 'Asamblea general extraordinaria')
            // The instant in the display zone (Madrid, UTC+1 in January)
            ->where('heldAssemblies.latest.heldAt', '2027-01-20T19:00:00+01:00')
            ->where('heldAssemblies.latest.agenda', ['Lectura y aprobación del acta anterior', 'Cuentas del ejercicio'])
            ->has('heldAssemblies.earlier', 2)
            ->where('heldAssemblies.earlier.0.year', 2026)
            ->has('heldAssemblies.earlier.0.assemblies', 2)
            ->where('heldAssemblies.earlier.0.assemblies.0.id', $second->id)
            ->where('heldAssemblies.earlier.0.assemblies.1.id', $first->id)
            ->where('heldAssemblies.earlier.1.year', 2024)
            ->has('heldAssemblies.earlier.1.assemblies', 1)
            ->where('heldAssemblies.earlier.1.assemblies.0.id', $old->id));
    }

    /**
     * 00:30 in Madrid on the 1st of January is 23:30 UTC on the 31st of December
     */
    public function test_the_year_is_the_display_zones(): void
    {
        $this->held('2027-01-20 18:00:00');
        $newYear = $this->held('2025-12-31 23:30:00');
        $newYearsEve = $this->held('2025-12-31 22:30:00');

        $this->portal(fn (Assert $page): Assert => $page
            ->where('heldAssemblies.earlier.0.year', 2026)
            ->where('heldAssemblies.earlier.0.assemblies.0.id', $newYear->id)
            ->where('heldAssemblies.earlier.1.year', 2025)
            ->where('heldAssemblies.earlier.1.assemblies.0.id', $newYearsEve->id));
    }

    public function test_the_online_link_is_never_sent_and_an_online_only_assembly_says_so(): void
    {
        $this->held('2027-01-20 18:00:00', ['place' => null, 'online_url' => 'https://meet.example.org/secreta']);
        $this->held('2026-01-20 18:00:00', ['place' => 'Local social', 'online_url' => 'https://meet.example.org/secreta']);
        // Neither can be read: nothing is said
        $this->held('2025-01-20 18:00:00', ['place' => null, 'online_url' => 'javascript:alert(1)']);

        $this->portal(function (Assert $page): void {
            $page->where('heldAssemblies.latest.place', 'En línea')
                ->where('heldAssemblies.earlier.0.assemblies.0.place', 'Local social')
                ->where('heldAssemblies.earlier.1.assemblies.0.place', null);
            $this->assertStringNotContainsString('meet.example.org', (string) json_encode($page->toArray()['props'], JSON_UNESCAPED_SLASHES));
        });
    }

    public function test_the_second_call_is_never_sent(): void
    {
        $this->held('2027-01-20 18:00:00', ['second_call_at' => '2027-01-20 18:30:00']);

        $this->portal(function (Assert $page): void {
            $page->missing('heldAssemblies.latest.secondCallAt');
            $this->assertStringNotContainsString('19:30', (string) json_encode($page->toArray()['props']['heldAssemblies'] ?? null));
        });
    }

    public function test_every_published_minutes_is_shown_with_its_approval_and_the_sites_own_download(): void
    {
        $assembly = $this->held('2027-01-20 18:00:00');
        $approved = $this->document(['title' => 'Acta', 'document_date' => '2027-01-20', 'assembly_id' => $assembly->id, 'approved_on' => '2027-02-10']);
        $annex = $this->document(['title' => 'Anexo del acta', 'document_date' => '2027-01-21', 'assembly_id' => $assembly->id]);
        // Of another assembly, and linked to none
        $this->document(['title' => 'Otra acta', 'assembly_id' => $this->held('2026-01-20 18:00:00')->id]);
        $this->document(['title' => 'Acta suelta']);

        $this->portal(fn (Assert $page): Assert => $page
            ->where('heldAssemblies.latest.minutes', [
                [
                    'id' => $approved->id,
                    'title' => 'Acta',
                    'kind' => 'PDF',
                    'bytes' => $approved->file_bytes,
                    'url' => '/transparencia/documentos/'.$approved->id,
                    'approval' => ['status' => 'approved', 'approvedOn' => '2027-02-10'],
                ],
                [
                    'id' => $annex->id,
                    'title' => 'Anexo del acta',
                    'kind' => 'PDF',
                    'bytes' => $annex->file_bytes,
                    'url' => '/transparencia/documentos/'.$annex->id,
                    'approval' => ['status' => 'pending', 'approvedOn' => null],
                ],
            ])
            ->has('heldAssemblies.earlier.0.assemblies.0.minutes', 1)
            // They stay in the list of documents too
            ->has('documents.0.documents', 4));
    }

    /**
     * The very same block, date included, with a draft as with nothing written.
     */
    public function test_nothing_tells_that_the_minutes_are_in_draft(): void
    {
        $assembly = $this->held('2027-01-20 18:00:00');
        $without = $this->block();
        $this->assertSame([], $without['heldAssemblies']['latest']['minutes'] ?? null);

        $this->travelTo(Carbon::parse('2027-02-20 12:00:00', 'UTC'));
        $draft = $this->document(['title' => 'Borrador secreto', 'status' => DocumentStatus::Draft->value, 'assembly_id' => $assembly->id]);
        $this->assertSame($without, $this->block());

        // Written first and linked afterwards, or edited
        $draft->update(['assembly_id' => null]);
        $draft->update(['assembly_id' => $assembly->id, 'title' => 'Otro borrador']);
        $this->assertSame($without, $this->block());
    }

    public function test_a_document_that_is_no_longer_minutes_is_not_shown_as_such(): void
    {
        $assembly = $this->held('2027-01-20 18:00:00');
        $this->document(['type' => DocumentType::Other->value, 'assembly_id' => $assembly->id]);

        $this->portal(fn (Assert $page): Assert => $page->where('heldAssemblies.latest.minutes', []));
    }

    public function test_the_notice_is_linked_only_while_it_is_a_published_notice(): void
    {
        $notice = $this->document(['type' => DocumentType::Notices->value, 'title' => 'Convocatoria de enero']);
        $this->held('2027-01-20 18:00:00', ['notice_document_id' => $notice->id]);

        $this->portal(fn (Assert $page): Assert => $page->where('heldAssemblies.latest.notice', [
            'title' => 'Convocatoria de enero',
            'url' => '/transparencia/documentos/'.$notice->id,
        ]));

        $notice->update(['status' => DocumentStatus::Draft->value]);

        $this->portal(fn (Assert $page): Assert => $page->where('heldAssemblies.latest.notice', null));
    }

    public function test_what_was_stored_is_cleaned_again_when_read(): void
    {
        $this->held('2027-01-20 18:00:00', ['place' => "Local\u{202E} social", 'agenda' => ["Cuentas\u{200B} del ejercicio", '   ']]);

        $this->portal(fn (Assert $page): Assert => $page
            ->where('heldAssemblies.latest.place', 'Local social')
            ->where('heldAssemblies.latest.agenda', ['Cuentas del ejercicio']));
    }

    public function test_many_years_take_as_many_queries_as_one_assembly(): void
    {
        $this->withNoticeAndMinutes('2027-01-20 18:00:00');
        // The first request also fills the caches the site keeps
        $this->queriesOfThePortal();
        $one = $this->queriesOfThePortal();

        foreach (range(2012, 2026) as $year) {
            $this->withNoticeAndMinutes($year.'-03-10 18:00:00');
        }

        $this->portal(fn (Assert $page): Assert => $page->has('heldAssemblies.earlier', 15));
        $this->assertSame($one, $this->queriesOfThePortal());
    }

    private function withNoticeAndMinutes(string $heldAt): void
    {
        $notice = $this->document(['type' => DocumentType::Notices->value]);
        $assembly = $this->held($heldAt, ['notice_document_id' => $notice->id]);
        $this->document(['assembly_id' => $assembly->id]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function held(string $heldAt, array $attributes = []): AssemblyModel
    {
        return $this->assembly(['held_at' => $heldAt, 'status' => AssemblyStatus::Held->value, ...$attributes]);
    }

    /**
     * @param  Closure(Assert): mixed  $assert
     */
    private function portal(Closure $assert): void
    {
        $this->actingAs($this->member)->get('/transparencia')->assertOk()->assertInertia($assert);
    }

    /**
     * @return array{heldAssemblies: array<string, array<string, mixed>>, updatedOn: mixed}
     */
    private function block(): array
    {
        $response = $this->actingAs($this->member)->get('/transparencia')->assertOk();
        $held = $response->inertiaProps('heldAssemblies');
        $this->assertIsArray($held);

        /** @var array<string, array<string, mixed>> $held */
        return ['heldAssemblies' => $held, 'updatedOn' => $response->inertiaProps('updates.held_assemblies')];
    }

    private function queriesOfThePortal(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->member)->get('/transparencia')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
