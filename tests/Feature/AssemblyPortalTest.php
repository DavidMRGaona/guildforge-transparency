<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\Tests\Support\StoresDatesInAZone;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Próxima asamblea» in `/transparencia`: the next assembly still called, from today on (a day of
 * the display zone), with the others of that same day, with its date in the display zone, place or link, agenda, its notice only
 * when that document is published, and links to add it to a calendar. Without one, no block.
 */
final class AssemblyPortalTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesAssemblies;
    use CreatesTransparencyDocuments;
    use StoresDatesInAZone;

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
            ->assertInertia(fn (Assert $page): Assert => $page->component('Transparency/Index', false)->where('assemblies', []));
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
                ->where('assemblies.0.id', $next->id)
                ->where('assemblies.0.kind', 'extraordinary')
                ->where('assemblies.0.title', 'Asamblea general extraordinaria')
                // The instant in the display zone (Madrid, UTC+1 in March)
                ->where('assemblies.0.startsAt', '2027-03-01T19:00:00+01:00')
                ->where('assemblies.0.place', 'Local social')
                ->where('assemblies.0.onlineUrl', 'https://meet.example.org/asamblea')
                ->where('assemblies.0.agenda', ['Lectura del acta anterior', 'Elección de la junta'])
                ->where('assemblies.0.notice', null));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function storageZones(): iterable
    {
        yield 'dates kept in UTC' => ['UTC'];
        yield 'dates kept in Madrid' => ['Europe/Madrid'];
    }

    /**
     * The night between the two the clocks go back, and each one keeps the time it was written with
     */
    #[DataProvider('storageZones')]
    public function test_the_second_call_is_shown_in_the_display_zone(string $zone): void
    {
        $this->storeDatesIn($zone);
        $first = Carbon::parse('2027-10-30 19:00:00', 'Europe/Madrid');
        $second = Carbon::parse('2027-10-31 19:00:00', 'Europe/Madrid');
        $this->assertSame(25 * 60, (int) $first->diffInMinutes($second));
        $this->assembly(['held_at' => $first, 'second_call_at' => $second]);
        $this->assembly(['held_at' => $first->copy()->addHour()]);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('assemblies.0.startsAt', '2027-10-30T19:00:00+02:00')
                ->where('assemblies.0.secondCallAt', '2027-10-31T19:00:00+01:00')
                ->where('assemblies.1.secondCallAt', null));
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
                ->where('assemblies.0.id', $today->id)
                ->where('assemblies.0.startsAt', '2027-06-15T00:10:00+02:00'));
    }

    /**
     * An ordinary assembly and, right after it, an extraordinary one: both, in the order they are
     * held. Those of a later day wait for theirs.
     */
    public function test_the_block_shows_every_called_assembly_of_that_first_day_in_order(): void
    {
        $later = $this->assembly(['kind' => AssemblyKind::Extraordinary->value, 'held_at' => '2027-03-01 19:30:00']);
        $first = $this->assembly(['kind' => AssemblyKind::Ordinary->value, 'held_at' => '2027-03-01 18:00:00']);
        // 23:30 in Madrid the same day is 22:30 UTC: still that day for the site
        $lateThatDay = $this->assembly(['held_at' => '2027-03-01 22:30:00']);
        $this->assembly(['held_at' => '2027-03-01 18:45:00', 'status' => AssemblyStatus::Cancelled->value]);
        // 00:30 in Madrid the next day is 23:30 UTC the same day: another day for the site
        $this->assembly(['held_at' => '2027-03-01 23:30:00']);
        $this->assembly(['held_at' => '2027-03-02 18:00:00']);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('assemblies', 3)
                ->where('assemblies.0.id', $first->id)
                ->where('assemblies.1.id', $later->id)
                ->where('assemblies.1.title', 'Asamblea general extraordinaria')
                ->where('assemblies.2.id', $lateThatDay->id));
    }

    /**
     * With a second call on another day the assembly stays until that day ends in the display zone,
     * whatever is called meanwhile; without one, or with it the same day, only until its own ends.
     */
    public function test_an_assembly_stays_until_the_day_of_its_last_call_ends(): void
    {
        $twoDays = $this->assembly(['held_at' => '2027-03-01 18:00:00', 'second_call_at' => '2027-03-04 18:00:00'])->id;
        $oneDay = $this->assembly(['held_at' => '2027-03-01 18:15:00', 'second_call_at' => '2027-03-01 18:45:00'])->id;
        $alone = $this->assembly(['held_at' => '2027-03-01 18:30:00'])->id;
        $between = $this->assembly(['held_at' => '2027-03-03 18:00:00'])->id;
        $later = $this->assembly(['held_at' => '2027-03-20 18:00:00'])->id;
        $member = $this->member();

        foreach ([
            '2027-02-15 12:00' => [$twoDays, $oneDay, $alone],
            '2027-03-01 23:59' => [$twoDays, $oneDay, $alone],
            '2027-03-02 00:00' => [$twoDays, $between],
            '2027-03-04 00:00' => [$twoDays],
            '2027-03-04 23:59' => [$twoDays],
            '2027-03-05 00:00' => [$later],
        ] as $now => $shown) {
            $this->travelTo(Carbon::parse($now, 'Europe/Madrid'));
            $this->actingAs($member)->get('/transparencia')
                ->assertInertia(fn (Assert $page): Assert => $page->where('assemblies', fn (Collection $assemblies): bool => $assemblies->pluck('id')->all() === $shown));
        }
    }

    public function test_what_was_stored_is_cleaned_again_when_read(): void
    {
        $this->assembly([
            'place' => "Local\u{202E} social",
            'online_url' => 'javascript:alert(1)',
            'agenda' => ["Cuentas\u{200B} del ejercicio", '   '],
        ]);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('assemblies.0.place', 'Local social')
                ->where('assemblies.0.onlineUrl', null)
                ->where('assemblies.0.agenda', ['Cuentas del ejercicio']));
    }

    public function test_a_document_that_is_no_longer_a_notice_is_not_linked_as_one(): void
    {
        $notice = $this->document(['type' => DocumentType::Notices->value]);
        $this->assembly(['notice_document_id' => $notice->id]);
        $notice->update(['type' => DocumentType::Other->value]);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('assemblies.0.notice', null));
    }

    public function test_the_notice_is_linked_only_while_it_is_published(): void
    {
        $notice = $this->document(['type' => DocumentType::Notices->value, 'title' => 'Convocatoria de marzo']);
        $assembly = $this->assembly(['notice_document_id' => $notice->id]);

        $this->actingAs($member = $this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('assemblies.0.notice', [
                    'title' => 'Convocatoria de marzo',
                    'url' => route('transparency.documents.download', ['document' => $notice->id], absolute: false),
                ]));

        $notice->update(['status' => DocumentStatus::Draft->value]);

        $this->actingAs($member)->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('assemblies.0.id', $assembly->id)->where('assemblies.0.notice', null));
    }

    public function test_it_offers_google_outlook_and_the_members_own_calendar_file(): void
    {
        $assembly = $this->assembly(['held_at' => '2027-03-01 18:00:00', 'place' => 'Local social', 'agenda' => ['Cuentas del ejercicio']]);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('assemblies.0.calendarLinks.ics', route('transparency.assemblies.calendar', ['assembly' => $assembly->id], absolute: false))
                ->where('assemblies.0.calendarLinks.google', fn (string $url): bool => str_starts_with($url, 'https://calendar.google.com/calendar/render?')
                    && str_contains($url, 'dates=20270301T180000Z%2F20270301T')
                    && str_contains($url, 'text=Asamblea%20general%20ordinaria')
                    && str_contains($url, 'location=Local%20social')
                    && str_contains($url, 'Cuentas%20del%20ejercicio'))
                ->where('assemblies.0.calendarLinks.outlook', fn (string $url): bool => str_starts_with($url, 'https://outlook.live.com/calendar/0/deeplink/compose?')
                    && str_contains($url, 'startdt=2027-03-01T18%3A00%3A00Z')));
    }

    public function test_an_online_assembly_is_located_at_its_link(): void
    {
        $this->assembly(['place' => null, 'online_url' => 'https://meet.example.org/asamblea']);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('assemblies.0.place', null)
                ->where('assemblies.0.calendarLinks.google', fn (string $url): bool => str_contains($url, 'location='.rawurlencode('https://meet.example.org/asamblea'))));
    }

    public function test_nothing_of_the_assembly_reaches_an_account_that_is_not_a_member(): void
    {
        $this->assembly();

        $this->actingAs($this->panelAccountWith([]))->get('/transparencia')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page->missing('assemblies'));
    }
}
