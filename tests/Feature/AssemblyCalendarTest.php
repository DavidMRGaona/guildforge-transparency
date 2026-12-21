<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Http\Middleware\KeepOutOfSearchEngines;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Modules\ModuleTestCase;

/**
 * `/transparencia/asambleas/{id}/calendario.ics`: a called assembly as an iCalendar file, for
 * members only and never cached. Anything else (cancelled, held, unknown, malformed) answers the
 * same 404; nothing of it reaches the public calendar.
 */
final class AssemblyCalendarTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesAssemblies;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-02-15 12:00:00', 'UTC'));
    }

    public function test_a_member_downloads_a_called_assembly_as_an_icalendar_file(): void
    {
        $assembly = $this->assembly([
            'held_at' => '2027-03-01 18:00:00',
            'place' => 'Local social',
            'agenda' => ['Lectura del acta anterior', 'Cuentas del ejercicio'],
        ]);

        $response = $this->actingAs($this->member())->get($this->url($assembly->id));

        $response->assertOk();
        $this->assertStringStartsWith('text/calendar', (string) $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename=asamblea-2027-03-01.ics', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $response->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);

        $body = $this->unfolded($response);
        $this->assertStringContainsString("BEGIN:VEVENT\r\n", $body);
        $this->assertStringContainsString("SUMMARY:Asamblea general ordinaria\r\n", $body);
        $this->assertStringContainsString("DTSTART:20270301T180000Z\r\n", $body);
        $this->assertStringContainsString("LOCATION:Local social\r\n", $body);
        $this->assertStringContainsString('1. Lectura del acta anterior\n2. Cuentas del ejercicio', $body);
        $this->assertStringContainsString('UID:transparency.assembly-'.$assembly->id.'@', $body);
        $this->assertStringContainsString('URL:'.route('transparency.index'), $body);
    }

    public function test_the_address_is_named_by_the_route(): void
    {
        $this->assertSame(
            '/transparencia/asambleas/abc/calendario.ics',
            route('transparency.assemblies.calendar', ['assembly' => 'abc'], absolute: false),
        );
    }

    public function test_anything_but_a_called_assembly_answers_the_same_not_found(): void
    {
        $cancelled = $this->assembly(['status' => AssemblyStatus::Cancelled->value]);
        $held = $this->assembly(['status' => AssemblyStatus::Held->value]);
        $member = $this->member();

        $answers = [];

        foreach ([$cancelled->id, $held->id, '00000000-0000-4000-8000-000000000000', 'not-a-uuid'] as $id) {
            $response = $this->actingAs($member)->get($this->url($id));
            $response->assertNotFound();
            $answers[] = [$response->getStatusCode(), $response->headers->get('Content-Type')];
        }

        $this->assertCount(1, array_unique(array_map(serialize(...), $answers)));
    }

    public function test_an_id_in_capitals_still_finds_the_assembly(): void
    {
        $assembly = $this->assembly();

        $this->actingAs($this->member())->get($this->url(strtoupper($assembly->id)))->assertOk();
    }

    public function test_a_visitor_is_sent_to_sign_in(): void
    {
        $assembly = $this->assembly();

        $this->get($this->url($assembly->id))->assertRedirect(route('login'));
    }

    public function test_an_account_that_is_not_a_member_gets_the_members_only_page(): void
    {
        $assembly = $this->assembly();

        $response = $this->actingAs(UserModel::factory()->create())->get($this->url($assembly->id));

        $response->assertForbidden();
        $this->assertStringNotContainsString('BEGIN:VCALENDAR', (string) $response->getContent());
    }

    public function test_the_public_calendar_knows_nothing_of_assemblies(): void
    {
        $assembly = $this->assembly();

        $this->get('/calendario/transparency.assembly/'.$assembly->id.'.ics')->assertNotFound();
    }

    private function url(string $id): string
    {
        return '/transparencia/asambleas/'.$id.'/calendario.ics';
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function unfolded(TestResponse $response): string
    {
        return (string) preg_replace("/\r\n[ \t]/", '', (string) $response->getContent());
    }
}
