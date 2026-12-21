<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Próxima asamblea» in `/transparencia`: the next assembly still called, from today on (a day of
 * the display zone), with its date in the display zone, place or link, agenda, its notice only
 * when that document is published, and links to add it to a calendar. Without one, no block.
 */
final class AssemblyPortalTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesAssemblies;
    use CreatesTransparencyDocuments;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-02-15 12:00:00', 'UTC'));
    }

    public function test_without_a_called_assembly_there_is_no_block(): void
    {
        $this->assembly(['held_at' => '2027-03-01 18:00:00', 'status' => AssemblyStatus::Cancelled->value]);
        $this->assembly(['held_at' => '2027-01-10 18:00:00', 'status' => AssemblyStatus::Held->value]);
        $this->assembly(['held_at' => '2027-02-01 18:00:00']);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Transparency/Index', false)->where('assembly', null));
    }

    public function test_the_block_shows_the_earliest_called_assembly_still_to_come(): void
    {
        $this->assembly(['held_at' => '2027-05-01 16:00:00', 'place' => 'Más tarde']);
        $next = $this->assembly([
            'kind' => AssemblyKind::Extraordinary->value,
            'held_at' => '2027-03-01 18:00:00',
            'place' => 'Local social',
            'online_url' => 'https://meet.example.org/asamblea',
            'agenda' => ['Lectura del acta anterior', 'Elección de la junta'],
        ]);
        $this->assembly(['held_at' => '2027-02-20 18:00:00', 'status' => AssemblyStatus::Cancelled->value]);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('assembly.id', $next->id)
                ->where('assembly.kind', 'extraordinary')
                ->where('assembly.title', 'Asamblea general extraordinaria')
                // The instant in the display zone (Madrid, UTC+1 in March)
                ->where('assembly.startsAt', '2027-03-01T19:00:00+01:00')
                ->where('assembly.place', 'Local social')
                ->where('assembly.onlineUrl', 'https://meet.example.org/asamblea')
                ->where('assembly.agenda', ['Lectura del acta anterior', 'Elección de la junta'])
                ->where('assembly.notice', null));
    }

    /**
     * 00:30 in Madrid in summer is 22:30 UTC of the day before: an assembly that started at 00:10
     * today stays in the block all day, and one of 23:00 yesterday (still «today» in UTC) does not.
     */
    public function test_still_to_come_counts_from_the_start_of_the_display_day(): void
    {
        $this->travelTo(Carbon::parse('2027-06-15 00:30:00', 'Europe/Madrid'));
        $this->assertSame('2027-06-14', now('UTC')->toDateString());

        $this->assembly(['held_at' => '2027-06-14 21:00:00', 'place' => 'Ayer a las 23:00']);
        $today = $this->assembly(['held_at' => '2027-06-14 22:10:00', 'place' => 'Hoy a las 00:10']);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('assembly.id', $today->id)
                ->where('assembly.startsAt', '2027-06-15T00:10:00+02:00'));
    }

    public function test_the_notice_is_linked_only_while_it_is_published(): void
    {
        $notice = $this->document(['type' => DocumentType::Notices->value, 'title' => 'Convocatoria de marzo']);
        $assembly = $this->assembly(['notice_document_id' => $notice->id]);

        $this->actingAs($member = $this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('assembly.notice', [
                    'title' => 'Convocatoria de marzo',
                    'url' => route('transparency.documents.download', ['document' => $notice->id], absolute: false),
                ]));

        $notice->update(['status' => DocumentStatus::Draft->value]);

        $this->actingAs($member)->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('assembly.id', $assembly->id)->where('assembly.notice', null));
    }

    public function test_it_offers_google_outlook_and_the_members_own_calendar_file(): void
    {
        $assembly = $this->assembly(['held_at' => '2027-03-01 18:00:00', 'place' => 'Local social', 'agenda' => ['Cuentas del ejercicio']]);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('assembly.calendarLinks.ics', route('transparency.assemblies.calendar', ['assembly' => $assembly->id], absolute: false))
                ->where('assembly.calendarLinks.google', fn (string $url): bool => str_starts_with($url, 'https://calendar.google.com/calendar/render?')
                    && str_contains($url, 'dates=20270301T180000Z%2F20270301T')
                    && str_contains($url, 'text=Asamblea%20general%20ordinaria')
                    && str_contains($url, 'location=Local%20social')
                    && str_contains($url, 'Cuentas%20del%20ejercicio'))
                ->where('assembly.calendarLinks.outlook', fn (string $url): bool => str_starts_with($url, 'https://outlook.live.com/calendar/0/deeplink/compose?')
                    && str_contains($url, 'startdt=2027-03-01T18%3A00%3A00Z')));
    }

    public function test_an_online_assembly_is_located_at_its_link(): void
    {
        $this->assembly(['place' => null, 'online_url' => 'https://meet.example.org/asamblea']);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('assembly.place', null)
                ->where('assembly.calendarLinks.google', fn (string $url): bool => str_contains($url, 'location='.rawurlencode('https://meet.example.org/asamblea'))));
    }

    public function test_nothing_of_the_assembly_reaches_an_account_that_is_not_a_member(): void
    {
        $this->assembly();

        $this->actingAs($this->panelAccountWith([]))->get('/transparencia')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page->missing('assembly'));
    }
}
