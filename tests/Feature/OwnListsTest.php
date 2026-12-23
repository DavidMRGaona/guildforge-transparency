<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\AssociationFactsInterface;
use Modules\Transparency\Application\Services\BoardRosterInterface;
use Modules\Transparency\Application\Services\MembershipFiguresInterface;
use Modules\Transparency\Application\Services\PortalAssembliesInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Modules\Transparency\Application\Services\PublishedGrantsInterface;
use Modules\Transparency\Application\Services\RuleBookReaderInterface;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Tus solicitudes» and «Tus propuestas» in `/transparencia`: the member's own, five at a time, the
 * pending ones first and then the last answered. Another page is asked for alone, without working
 * out the rest of the portal.
 */
final class OwnListsTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private UserModel $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-02-15 12:00:00', 'UTC'));
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(takesAgendaProposals: true));
        $this->member = $this->member();
    }

    /**
     * @return iterable<string, array{string, string, string}> prop, page parameter and block
     */
    public static function lists(): iterable
    {
        yield 'requests' => ['documentRequests', 'solicitudes', 'requests'];
        yield 'proposals' => ['agendaProposals', 'propuestas', 'proposals'];
    }

    #[DataProvider('lists')]
    public function test_the_pending_ones_go_first_and_then_the_last_answered(string $prop, string $parameter, string $block): void
    {
        $this->own($prop, 'Respondida hace tiempo', '2027-02-01 10:00:00', answered: '2027-02-02 10:00:00');
        $this->own($prop, 'Pendiente vieja', '2026-12-01 10:00:00');
        // Sent long ago and answered now: the notice of the answer leads here
        $this->own($prop, 'Recién respondida', '2026-11-01 10:00:00', answered: '2027-02-15 10:00:00');
        $this->own($prop, 'Respondida a la vez, enviada antes', '2027-01-01 10:00:00', answered: '2027-02-02 10:00:00');
        $this->own($prop, 'Pendiente nueva', '2027-01-15 10:00:00');

        $this->assertSame(
            ['Pendiente nueva', 'Pendiente vieja', 'Recién respondida', 'Respondida hace tiempo', 'Respondida a la vez, enviada antes'],
            $this->titles($prop, $this->portal()),
        );
    }

    #[DataProvider('lists')]
    public function test_those_sent_at_the_same_time_keep_their_place_across_the_pages(string $prop, string $parameter, string $block): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->own($prop, 'A la vez '.$i, '2027-02-01 10:00:00');
        }

        $seen = [];
        foreach ([1, 2, 3] as $page) {
            $seen = [...$seen, ...$this->titles($prop, $this->portal([$parameter => $page]))];
        }

        // The ids grow as they are written, so the last one goes first
        $this->assertSame(array_map(static fn (int $i): string => 'A la vez '.$i, range(11, 0)), $seen);
    }

    #[DataProvider('lists')]
    public function test_every_one_is_reached_five_at_a_time_with_none_left_out_in_silence(string $prop, string $parameter, string $block): void
    {
        for ($i = 1; $i <= 62; $i++) {
            $this->own($prop, 'Número '.$i, Carbon::parse('2027-01-01 10:00:00')->addMinutes($i)->toDateTimeString());
        }

        $this->portal()->assertInertia(fn (Assert $page): Assert => $page
            ->has("{$prop}.items", 5)
            ->where("{$prop}.page", 1)
            ->where("{$prop}.pages", 13));
        $this->assertSame(['Número 62', 'Número 61', 'Número 60', 'Número 59', 'Número 58'], $this->titles($prop, $this->portal()));
        $this->assertSame(['Número 2', 'Número 1'], $this->titles($prop, $this->portal([$parameter => 13])));
    }

    #[DataProvider('lists')]
    public function test_a_page_that_is_not_there_leads_to_the_nearest_one(string $prop, string $parameter, string $block): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->own($prop, 'Número '.$i, '2027-02-01 10:00:0'.$i);
        }

        foreach (['3' => 2, '99999999999999999999999' => 2, '0' => 1, '-1' => 1, 'dos' => 1, '1.5' => 1, '' => 1] as $asked => $shown) {
            $this->portal([$parameter => (string) $asked])->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page->where("{$prop}.page", $shown)->where("{$prop}.pages", 2));
        }

        $this->portal([$parameter => ['2']])->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where("{$prop}.page", 1));
    }

    #[DataProvider('lists')]
    public function test_the_page_is_always_of_the_account_that_asks(string $prop, string $parameter, string $block): void
    {
        $someoneElse = $this->member();
        for ($i = 0; $i < 11; $i++) {
            $this->own($prop, 'Ajena '.$i, '2027-02-01 10:00:00', of: $someoneElse);
        }
        $this->own($prop, 'Mía', '2027-01-01 10:00:00');

        foreach ([$this->portal([$parameter => 2]), $this->alone($prop, [$parameter => 2, 'user_id' => $someoneElse->id])] as $response) {
            $this->assertSame(['Mía'], $this->titles($prop, $response));
            $response->assertDontSee('Ajena');
            $this->assertSame(1, $this->listIn($response, $prop)['pages']);
        }
    }

    #[DataProvider('lists')]
    public function test_the_day_of_the_block_counts_every_one_not_only_those_of_the_page(string $prop, string $parameter, string $block): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->own($prop, 'Pendiente '.$i, '2027-01-10 10:00:00');
        }
        // On the second page, and the last thing that happened; past midnight in the display zone
        $this->own($prop, 'Respondida', '2026-05-01 10:00:00', answered: '2027-02-12 23:30:00');

        $this->portal()->assertInertia(fn (Assert $page): Assert => $page->where('updates.'.$block, '2027-02-13'));
    }

    /**
     * Days of the display zone, whatever the one instants are stored in
     */
    #[DataProvider('lists')]
    public function test_each_one_says_the_day_it_was_sent_and_the_one_it_was_answered(string $prop, string $parameter, string $block): void
    {
        $this->own($prop, 'Pendiente', '2027-01-31 23:30:00');
        // Past midnight for the site, still the day before in UTC
        $this->own($prop, 'Respondida', '2027-02-01 22:30:00', answered: '2027-02-12 23:30:00');

        $this->portal()->assertInertia(fn (Assert $page): Assert => $page
            ->where("{$prop}.items.0.createdOn", '2027-02-01')
            ->where("{$prop}.items.0.answeredOn", null)
            ->where("{$prop}.items.1.createdOn", '2027-02-01')
            ->where("{$prop}.items.1.answeredOn", '2027-02-13'));
    }

    /**
     * Turning a page brings its list and nothing else: no other block is worked out for it
     */
    #[DataProvider('lists')]
    public function test_another_page_is_brought_alone(string $prop, string $parameter, string $block): void
    {
        for ($i = 0; $i < 7; $i++) {
            $this->own($prop, 'Número '.$i, '2027-02-01 10:00:0'.$i);
        }
        $version = $this->portal()->inertiaPage()['version'] ?? '';

        foreach ([
            [RuleBookReaderInterface::class, 'summaries'],
            [PortalAssembliesInterface::class, 'nextDay'],
            [PortalAssembliesInterface::class, 'held'],
            [AssociationFactsInterface::class, 'forMembers'],
            [BoardRosterInterface::class, 'current'],
            [MembershipFiguresInterface::class, 'today'],
            [PublishedGrantsInterface::class, 'years'],
            [PublishedDocumentsInterface::class, 'overview'],
        ] as [$service, $method]) {
            $double = $this->createMock($service);
            $double->expects($this->never())->method($method);
            $this->app->instance($service, $double);
        }

        $response = $this->alone($prop, [$parameter => 2], $version);

        $this->assertSame(['Número 1', 'Número 0'], $this->titles($prop, $response));
        $this->assertSame(2, $response->json("props.{$prop}.page"));
        $other = $prop === 'documentRequests' ? 'agendaProposals' : 'documentRequests';
        foreach ([$other, 'rules', 'updates', 'documents', 'documentsSummary', 'seo'] as $absent) {
            $response->assertJsonMissingPath('props.'.$absent);
        }
    }

    #[DataProvider('lists')]
    public function test_the_queries_do_not_grow_with_the_list(string $prop, string $parameter, string $block): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->own($prop, 'Número '.$i, '2027-02-01 10:00:00');
        }
        $version = $this->portal()->inertiaPage()['version'] ?? '';
        $few = $this->queriesOf(fn (): TestResponse => $this->alone($prop, [$parameter => 1], $version));

        for ($i = 0; $i < 54; $i++) {
            $this->own($prop, 'Más '.$i, '2027-02-01 10:00:00');
        }

        $this->assertSame($few, $this->queriesOf(fn (): TestResponse => $this->alone($prop, [$parameter => 7], $version)));
        // The total with the last day, and the page
        $this->assertCount(2, array_filter($few, static fn (string $sql): bool => str_contains($sql, $prop === 'documentRequests' ? 'from "transparency_document_requests"' : 'from "transparency_agenda_proposals"')));
    }

    #[DataProvider('lists')]
    public function test_one_sent_from_another_page_is_the_first_of_the_first_page(string $prop, string $parameter, string $block): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->own($prop, 'Pendiente '.$i, '2027-02-01 10:00:00');
        }

        $this->actingAs($this->member)->from("/transparencia?{$parameter}=2")
            ->followingRedirects()
            ->post('/transparencia/'.$parameter, [$this->title($prop) => 'Recién enviada', 'reason' => 'Porque sí'])
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where("{$prop}.page", 1)
                ->where("{$prop}.items.0.".$this->title($prop), 'Recién enviada'));
    }

    #[DataProvider('lists')]
    public function test_one_refused_leaves_the_list_on_its_page(string $prop, string $parameter, string $block): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->own($prop, 'Pendiente '.$i, '2027-02-01 10:00:00');
        }

        $this->actingAs($this->member)->from("/transparencia?{$parameter}=2")
            ->followingRedirects()
            ->post('/transparencia/'.$parameter, [$this->title($prop) => ''])
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where("{$prop}.page", 2)
                ->has('errors.'.$this->title($prop)));
    }

    /**
     * Asking for a list alone goes through the same doors as the portal
     */
    #[DataProvider('lists')]
    public function test_a_list_alone_is_for_members_with_their_session_open(string $prop, string $parameter, string $block): void
    {
        $formerMember = UserModel::factory()->create();
        $this->own($prop, 'De antes', '2027-02-01 10:00:00', of: $formerMember);
        $headers = $this->aloneHeaders($prop, (string) ($this->portal()->inertiaPage()['version'] ?? ''));

        $this->actingAs($formerMember)->get("/transparencia?{$parameter}=1", $headers)
            ->assertForbidden()
            ->assertJsonPath('component', 'Transparency/MembersOnly')
            ->assertJsonMissingPath('props.'.$prop)
            ->assertDontSee('De antes');

        Auth::logout();
        $this->get("/transparencia?{$parameter}=1", $headers)->assertRedirect(route('login'));
    }

    private function own(string $prop, string $title, string $sentAt, ?string $answered = null, ?UserModel $of = null): void
    {
        $common = [
            'user_id' => ($of ?? $this->member)->id,
            'status' => $answered === null ? 'pending' : 'rejected',
            'response' => $answered === null ? null : 'No.',
            'closed_at' => $answered,
            'created_at' => $sentAt,
        ];

        $prop === 'documentRequests'
            ? (new DocumentRequestModel)->forceFill([...$common, 'document' => $title, 'purpose' => 'Detalles'])->save()
            : (new AgendaProposalModel)->forceFill([...$common, 'point' => $title, 'reason' => 'Motivo'])->save();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return TestResponse<Response>
     */
    private function portal(array $query = []): TestResponse
    {
        return $this->actingAs($this->member)->get('/transparencia?'.http_build_query($query))->assertOk();
    }

    /**
     * As the browser asks for one list alone (an Inertia partial reload)
     *
     * @param  array<string, mixed>  $query
     * @return TestResponse<Response>
     */
    private function alone(string $prop, array $query, ?string $version = null): TestResponse
    {
        $version ??= (string) ($this->portal()->inertiaPage()['version'] ?? '');

        return $this->actingAs($this->member)->get('/transparencia?'.http_build_query($query), $this->aloneHeaders($prop, $version))->assertOk();
    }

    /**
     * @return array<string, string>
     */
    private function aloneHeaders(string $prop, string $version): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version,
            'X-Inertia-Partial-Component' => 'Transparency/Index',
            'X-Inertia-Partial-Data' => $prop,
        ];
    }

    private function title(string $prop): string
    {
        return $prop === 'documentRequests' ? 'document' : 'point';
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return list<string>
     */
    private function titles(string $prop, TestResponse $response): array
    {
        return array_column($this->listIn($response, $prop)['items'], $this->title($prop));
    }

    /**
     * @param  TestResponse<Response>  $response  the whole page, or the list alone
     * @return array{items: list<array<string, string>>, page: int, pages: int}
     */
    private function listIn(TestResponse $response, string $prop): array
    {
        /** @var array{items: list<array<string, string>>, page: int, pages: int} $list */
        $list = $response->headers->get('X-Inertia') === 'true'
            ? $response->json('props.'.$prop)
            : $response->inertiaProps($prop);

        return $list;
    }

    /**
     * @param  callable(): TestResponse<Response>  $request
     * @return list<string>
     */
    private function queriesOf(callable $request): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request();
        DB::disableQueryLog();

        // Which page it is does not make another query of it
        return array_map(static fn (string $sql): string => (string) preg_replace('/offset \d+/', 'offset ?', $sql), array_column(DB::getQueryLog(), 'query'));
    }
}
