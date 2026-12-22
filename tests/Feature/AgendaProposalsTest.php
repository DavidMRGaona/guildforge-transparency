<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Impersonation\Services\ImpersonationServiceInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Http\Middleware\KeepOutOfSearchEngines;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use Modules\Transparency\Application\DTOs\NextProposalAssemblyDTO;
use Modules\Transparency\Application\Services\AgendaProposalServiceInterface;
use Modules\Transparency\Domain\AssemblyRules;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\ProposalStatus;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\ValueObjects\OneLineText;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;
use Modules\Transparency\Tests\Support\BuildsMembers;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\SuggestsAgendaItems;
use Modules\Transparency\TransparencyServiceProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Proponer un punto para el orden del día»: while the board takes them, a member suggests an item
 * for the agenda, reads which assembly it is for and, later, the board's written answer. Only their
 * own are ever shown.
 */
final class AgendaProposalsTest extends ModuleTestCase
{
    use BuildsMembers;
    use CreatesAssemblies;
    use CreatesRuleVersions;
    use SuggestsAgendaItems;

    private const string URL = '/transparencia/propuestas';

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->travelTo(Carbon::parse('2027-02-15 12:00:00', 'Europe/Madrid'));
        $this->takeProposals();
    }

    /**
     * @return array<string, string>
     */
    private function valid(): array
    {
        return ['point' => 'Comprar mesas nuevas', 'reason' => 'Las de ahora cojean.'];
    }

    public function test_it_is_off_until_the_board_turns_it_on(): void
    {
        $this->takeProposals(false);
        $member = $this->member();

        $this->actingAs($member)->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->missingAll(['agendaProposals', 'proposalUrl', 'proposalLimits', 'proposalAssembly', 'statutesUrl']));
        $this->actingAs($member)->post(self::URL, $this->valid())
            ->assertRedirect(route('transparency.index'))
            // An error, so the page keeps what was written and says it was not sent
            ->assertSessionHasErrors(['closed' => __('transparency::messages.proposals.closed')])
            ->assertSessionMissing('success');
        $this->actingAs($member)->postJson(self::URL, $this->valid())
            ->assertForbidden()
            ->assertJson(['error' => 'proposals_closed']);

        for ($attempt = 0; $attempt < TransparencyServiceProvider::PROPOSALS_PER_HOUR; $attempt++) {
            $this->actingAs($member)->post(self::URL, $this->valid());
        }

        $this->assertSame(0, AgendaProposalModel::query()->count());
        Notification::assertNothingSent();

        // None of those counted
        $this->takeProposals();
        $this->actingAs($member)->post(self::URL, $this->valid())->assertSessionHas('success');
    }

    public function test_turned_off_again_whoever_already_proposed_still_reads_theirs(): void
    {
        $member = $this->member();
        $this->proposal($member);
        $this->takeProposals(false);

        $this->actingAs($member)->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->has('agendaProposals', 1)
            ->missingAll(['proposalUrl', 'proposalLimits', 'proposalAssembly', 'statutesUrl']));
        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->missing('agendaProposals'));
    }

    public function test_a_member_proposes_with_no_assembly_called_and_reads_it_in_the_portal(): void
    {
        $member = $this->member();

        $this->actingAs($member)->post(self::URL, $this->valid())
            ->assertRedirect(route('transparency.index'))
            ->assertSessionHas('success', __('transparency::messages.proposals.sent'));

        $stored = AgendaProposalModel::query()->firstOrFail();
        $this->assertSame($member->id, $stored->user_id);
        $this->assertSame(ProposalStatus::Pending, $stored->status);
        $this->assertNull($stored->assembly_id);
        $this->assertNull($stored->assembly_kind);
        $this->assertNull($stored->assembly_held_at);

        $this->actingAs($member)->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->component('Transparency/Index', false)
            ->has('agendaProposals', 1)
            ->where('agendaProposals.0', [
                'id' => $stored->id,
                'point' => 'Comprar mesas nuevas',
                'reason' => 'Las de ahora cojean.',
                'status' => 'pending',
                'response' => null,
                'assembly' => null,
                'forComing' => true,
                'createdOn' => '2027-02-15',
            ])
            ->where('proposalUrl', self::URL)
            ->where('proposalLimits', ['point' => 300, 'reason' => 1000])
            ->where('proposalAssembly', null)
            ->where('updates.proposals', '2027-02-15'));
    }

    public function test_it_goes_to_the_next_assembly_called_until_its_last_day_included(): void
    {
        $assembly = $this->assembly(['proposals_until' => '2027-02-20']);
        $this->assembly(['held_at' => '2027-06-01 18:00:00']);
        $member = $this->member();

        // The last day, almost over in the site's zone
        $this->travelTo(Carbon::parse('2027-02-20 23:59:00', 'Europe/Madrid'));
        $this->actingAs($member)->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->where('proposalAssembly', ['name' => 'asamblea general ordinaria', 'day' => '2027-03-01', 'until' => '2027-02-20', 'open' => true]));
        $this->actingAs($member)->post(self::URL, $this->valid())
            ->assertSessionHas('success', __('transparency::messages.proposals.sent_for', ['assembly' => 'asamblea general ordinaria', 'date' => '1 de marzo de 2027']));

        $stored = AgendaProposalModel::query()->firstOrFail();
        $this->assertSame($assembly->id, $stored->assembly_id);
        $this->assertSame(AssemblyKind::Ordinary, $stored->assembly_kind);
        $this->assertEquals($assembly->held_at, $stored->assembly_held_at);
        $this->actingAs($member)->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('agendaProposals.0.assembly', ['name' => 'asamblea general ordinaria', 'day' => '2027-03-01', 'calledOff' => false])
                ->where('agendaProposals.0.forComing', false));

        // A minute later it is still taken, for another assembly
        $this->travelTo(Carbon::parse('2027-02-21 00:01:00', 'Europe/Madrid'));
        $this->actingAs($member)->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('proposalAssembly.open', false)->has('proposalUrl'));
        $this->actingAs($member)->post(self::URL, ['point' => 'Otro punto', 'reason' => 'Porque sí.'])
            ->assertSessionHas('success', __('transparency::messages.proposals.sent'));
        $this->assertNull(AgendaProposalModel::query()->where('point', 'Otro punto')->firstOrFail()->assembly_id);
    }

    public function test_without_a_last_day_it_goes_to_the_assembly_until_it_starts(): void
    {
        $assembly = $this->assembly();
        $member = $this->member();
        $next = static fn (): ?NextProposalAssemblyDTO => app(AgendaProposalServiceInterface::class)->nextAssembly();

        $this->travelTo($assembly->held_at->subMinute());
        $this->assertTrue($next()?->open);
        $this->assertSame($assembly->id, $this->proposal($member)->assembly_id);

        $this->travelTo($assembly->held_at);
        $this->assertNull($next());
        $this->assertNull($this->proposal($member)->assembly_id);
    }

    /**
     * Neither one cancelled or held, nor any while the board keeps the block of the next assembly
     * hidden: the page must not tell of an assembly it does not show.
     */
    public function test_only_an_assembly_called_and_shown_is_ever_named(): void
    {
        $this->assembly(['status' => AssemblyStatus::Cancelled->value]);
        $this->assembly(['held_at' => '2027-02-01 18:00:00', 'status' => AssemblyStatus::Held->value]);
        $service = app(AgendaProposalServiceInterface::class);
        $this->assertNull($service->nextAssembly());

        $this->assembly();
        $this->assertNotNull($service->nextAssembly());

        $this->takeProposals(true, PortalBlock::Assembly);
        $this->assertNull(app(AgendaProposalServiceInterface::class)->nextAssembly());
        $this->assertNull($this->proposal($this->member())->assembly_id);
    }

    /**
     * What a form sends about the assembly counts for nothing: the server decides
     */
    public function test_the_assembly_never_comes_from_the_form(): void
    {
        $other = $this->assembly(['held_at' => '2027-06-01 18:00:00']);
        $next = $this->assembly();

        $this->actingAs($this->member())->post(self::URL, [...$this->valid(), 'assembly_id' => $other->id, 'status' => 'accepted'])
            ->assertSessionHas('success');

        $stored = AgendaProposalModel::query()->firstOrFail();
        $this->assertSame($next->id, $stored->assembly_id);
        $this->assertSame(ProposalStatus::Pending, $stored->status);
    }

    public function test_a_proposal_outlives_its_assembly_and_says_when_it_is_not_held(): void
    {
        $assembly = $this->assembly();
        $member = $this->member();
        $proposal = $this->proposal($member);
        $service = app(AgendaProposalServiceInterface::class);

        // Moved: the day it is now
        $assembly->update(['held_at' => '2027-03-08 18:00:00']);
        $moved = ['name' => 'asamblea general ordinaria', 'day' => '2027-03-08', 'calledOff' => false];
        $this->assertSame($moved, $service->ownProposals($member->id)[0]->toArray()['assembly']);

        // Told alike whether it was cancelled or deleted
        $assembly->update(['status' => AssemblyStatus::Cancelled]);
        $this->assertSame([...$moved, 'calledOff' => true], $service->ownProposals($member->id)[0]->toArray()['assembly']);

        $assembly->update(['status' => AssemblyStatus::Called]);
        $assembly->delete();
        $this->assertNull($proposal->refresh()->assembly_id);
        $this->assertSame([...$moved, 'calledOff' => true], $service->ownProposals($member->id)[0]->toArray()['assembly']);
    }

    /**
     * Deleting the record of an assembly that was held does not mean it was not
     */
    public function test_an_assembly_deleted_after_it_was_held_is_not_told_as_cancelled(): void
    {
        $assembly = $this->assembly();
        $member = $this->member();
        $this->proposal($member);
        $this->travelTo($assembly->held_at->addDay());
        $assembly->update(['status' => AssemblyStatus::Held]);
        $assembly->delete();

        $this->assertFalse(app(AgendaProposalServiceInterface::class)->ownProposals($member->id)[0]->assembly?->calledOff);
    }

    /**
     * Hidden, the portal tells nothing of any assembly: neither the ones already named, nor that one
     * was cancelled, nor that a proposal is for a coming one.
     */
    public function test_with_the_next_assembly_hidden_the_own_ones_name_none(): void
    {
        $assembly = $this->assembly();
        $member = $this->member();
        $this->proposal($member);
        $assembly->update(['status' => AssemblyStatus::Cancelled]);
        $this->proposal($member, 'Sin asamblea');
        $this->takeProposals(true, PortalBlock::Assembly);

        $response = $this->actingAs($member)->get('/transparencia');

        $response->assertInertia(fn (Assert $page): Assert => $page
            ->has('agendaProposals', 2)
            ->where('agendaProposals.0.assembly', null)
            ->where('agendaProposals.0.forComing', false)
            ->where('agendaProposals.1.assembly', null)
            ->where('agendaProposals.1.forComing', false));
    }

    /**
     * Only the next one counts: a later assembly still open does not take what came late for it
     */
    public function test_with_the_time_of_the_first_assembly_over_a_later_one_open_does_not_take_them(): void
    {
        $this->assembly(['proposals_until' => '2027-02-14']);
        $this->assembly(['held_at' => '2027-06-01 18:00:00', 'proposals_until' => '2027-05-20']);

        $next = app(AgendaProposalServiceInterface::class)->nextAssembly();
        $this->assertSame('2027-03-01', $next?->assembly->day);
        $this->assertFalse($next->open);
        $this->assertNull($this->proposal($this->member())->assembly_id);
    }

    /**
     * Held until the proposal is saved, so the assembly it names cannot be deleted meanwhile
     */
    public function test_the_assembly_is_locked_while_the_proposal_is_saved(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Only PostgreSQL locks rows.');
        }

        $this->assembly();
        $member = $this->member();
        DB::enableQueryLog();
        $this->proposal($member);

        $locking = array_filter(
            DB::getQueryLog(),
            static fn (array $query): bool => str_contains((string) $query['query'], 'transparency_assemblies') && str_ends_with((string) $query['query'], 'for share'),
        );
        $this->assertCount(1, $locking);
    }

    public function test_the_statutes_are_linked_only_with_a_version_in_force(): void
    {
        $member = $this->member();
        $this->proposed(RuleKind::Statutes, '2027-03-01');
        $this->inForce(RuleKind::InternalRules, '2020-05-01');
        $this->actingAs($member)->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->has('proposalUrl')->where('statutesUrl', null));

        $this->inForce(RuleKind::Statutes, '2020-05-01');
        $this->actingAs($member)->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('statutesUrl', '/transparencia/estatutos'));
    }

    public function test_only_members_may_propose(): void
    {
        $this->post(self::URL, $this->valid())->assertRedirect(route('login'));

        $response = $this->actingAs(UserModel::factory()->create())->post(self::URL, $this->valid());
        $response->assertForbidden();
        $response->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);

        $this->assertSame(0, AgendaProposalModel::query()->count());
    }

    public function test_both_texts_are_required_and_limited(): void
    {
        $member = $this->member();

        foreach ([
            ['point' => '', 'reason' => ''],
            ['point' => str_repeat('a', AssemblyRules::AGENDA_ITEM_MAX_LENGTH + 1), 'reason' => str_repeat('b', 1001)],
            ['point' => 5, 'reason' => ['a']],
        ] as $input) {
            $this->actingAs($member)->post(self::URL, $input)->assertSessionHasErrors(['point', 'reason']);
        }

        // Only invisible characters is empty, and so are marks with nothing under them
        foreach (["\u{202E}\u{200B}\u{0007}", "\u{FE0F}", "\u{0301}", "\u{3164}"] as $invisible) {
            $this->actingAs($member)->post(self::URL, ['point' => $invisible, 'reason' => 'x'])->assertSessionHasErrors(['point']);
        }
        $this->actingAs($member)->post(self::URL, ['point' => 'Mesas', 'reason' => "\u{200B}\n\u{2060}"])->assertSessionHasErrors(['reason']);
        $this->actingAs($member)->postJson(self::URL, ['point' => ['x'], 'reason' => 7])->assertUnprocessable();
        $this->assertSame(0, AgendaProposalModel::query()->count());

        $this->actingAs($member)->post(self::URL, ['point' => str_repeat('ñ', AssemblyRules::AGENDA_ITEM_MAX_LENGTH), 'reason' => str_repeat('ñ', 1000)])
            ->assertSessionHasNoErrors();
    }

    /**
     * The point is kept as an item of the agenda is, so an accepted one can be copied there as it is
     */
    public function test_texts_are_kept_as_plain_text_and_the_point_as_an_item_of_the_agenda(): void
    {
        $this->actingAs($this->member())->post(self::URL, [
            'point' => "  <b>Mesas</b>\u{202E}\u{200B}\n nuevas ",
            'reason' => "Hacen\u{0007} falta\r\n\r\n\r\n\r\npara jugar.\u{200F}",
        ])->assertSessionHasNoErrors();

        $stored = AgendaProposalModel::query()->firstOrFail();
        $this->assertSame('<b>Mesas</b> nuevas', $stored->point);
        $this->assertSame([$stored->point], AssemblyRules::agenda([$stored->point]));
        $this->assertMatchesRegularExpression(OneLineText::PLAIN_PATTERN, $stored->point);
        $this->assertSame("Hacen falta\n\npara jugar.", $stored->reason);
    }

    public function test_an_account_has_its_own_limit_apart_from_the_requests(): void
    {
        $member = $this->member();

        // Neither forms with errors nor requests for documents count
        for ($i = 0; $i < TransparencyServiceProvider::PROPOSALS_PER_HOUR + 2; $i++) {
            $this->actingAs($member)->post(self::URL, ['point' => '', 'reason' => ''])->assertSessionHasErrors(['point', 'reason']);
        }
        for ($i = 0; $i < TransparencyServiceProvider::REQUESTS_PER_HOUR; $i++) {
            $this->actingAs($member)->post('/transparencia/solicitudes', ['document' => 'Acta', 'purpose' => 'Leerla'])->assertSessionHas('success');
        }

        for ($i = 0; $i < TransparencyServiceProvider::PROPOSALS_PER_HOUR; $i++) {
            $this->actingAs($member)->post(self::URL, $this->valid())->assertSessionHas('success');
        }

        $this->actingAs($member)->post(self::URL, $this->valid())
            ->assertRedirect()
            ->assertSessionHasErrors(['point' => __('transparency::messages.proposals.too_many')])
            ->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);
        $this->actingAs($member)->postJson(self::URL, $this->valid())->assertTooManyRequests();
        $this->assertSame(TransparencyServiceProvider::PROPOSALS_PER_HOUR, AgendaProposalModel::query()->count());

        $this->actingAs($this->member())->post(self::URL, $this->valid())->assertSessionHas('success');
    }

    public function test_a_member_sees_only_their_own_with_the_answer_and_never_who_gave_it(): void
    {
        $service = app(AgendaProposalServiceInterface::class);
        $mine = $this->member();
        $manager = $this->manager(['display_name' => 'Presidenta']);
        $proposal = $this->proposal($mine);
        $this->proposal($this->member(), 'Punto de otra persona');
        $service->close($proposal->id, $manager->id, ProposalStatus::Accepted, 'La llevaremos.');

        $response = $this->actingAs($mine)->get('/transparencia');

        $response->assertInertia(fn (Assert $page): Assert => $page
            ->has('agendaProposals', 1)
            ->where('agendaProposals.0.status', 'accepted')
            ->where('agendaProposals.0.response', 'La llevaremos.'));
        $response->assertDontSee('Punto de otra persona');
        $response->assertDontSee($manager->id);
        $response->assertDontSee('Presidenta');
        // Managing the portal shows nobody else's in the page either: they are in the panel
        $this->actingAs($manager)->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('agendaProposals', []));
    }

    public function test_the_portal_lists_at_most_the_fifty_latest_of_the_member(): void
    {
        $member = $this->member();
        for ($i = 0; $i < 52; $i++) {
            $this->proposal($member, 'Punto '.$i);
        }

        $this->assertCount(50, app(AgendaProposalServiceInterface::class)->ownProposals($member->id));
    }

    public function test_it_is_closed_once_for_good_and_the_agenda_stays_as_it_was(): void
    {
        $service = app(AgendaProposalServiceInterface::class);
        $assembly = $this->assembly();
        $manager = $this->manager();
        $other = $this->manager();
        $id = $this->proposal($this->member())->id;

        $this->assertTrue($service->close($id, $manager->id, ProposalStatus::Accepted, ' Sí. '));
        $this->assertFalse($service->close($id, $other->id, ProposalStatus::Rejected, 'No.'));

        $stored = AgendaProposalModel::query()->findOrFail($id);
        $this->assertSame(ProposalStatus::Accepted, $stored->status);
        $this->assertSame('Sí.', $stored->response);
        $this->assertSame($manager->id, $stored->closed_by);
        $this->assertNotNull($stored->closed_at);
        $this->assertSame(['Lectura y aprobación del acta anterior', 'Cuentas del ejercicio'], $assembly->refresh()->agenda);
    }

    public function test_it_is_never_closed_without_an_answer_nor_left_pending(): void
    {
        $service = app(AgendaProposalServiceInterface::class);
        $manager = $this->manager();
        $id = $this->proposal($this->member())->id;

        foreach ([[ProposalStatus::Accepted, "  \u{202E} "], [ProposalStatus::Pending, 'Hola']] as [$outcome, $answer]) {
            try {
                $service->close($id, $manager->id, $outcome, $answer);
                $this->fail('It was closed.');
            } catch (InvalidArgumentException) {
                $this->assertSame(ProposalStatus::Pending, AgendaProposalModel::query()->findOrFail($id)->status);
            }
        }
    }

    public function test_nothing_is_written_while_only_looking_as_the_member(): void
    {
        $member = $this->member();
        $admin = UserModel::factory()->admin()->create();
        $this->actingAs($admin);
        app(ImpersonationServiceInterface::class)->start($admin, $member, ImpersonationMode::ReadOnly);

        $this->postJson(self::URL, $this->valid())
            ->assertForbidden()
            ->assertJsonPath('error', 'impersonation_read_only');
        $this->assertSame(0, AgendaProposalModel::query()->count());
    }

    public function test_nobody_is_told_of_anything_while_impersonating(): void
    {
        $manager = $this->manager();
        $member = $this->member();
        app(ImpersonationContext::class)->activate(UserModel::factory()->create(), $member, ImpersonationMode::Simulate, 'log-id');

        $id = $this->proposal($member)->id;
        app(AgendaProposalServiceInterface::class)->close($id, $manager->id, ProposalStatus::Accepted, 'Sí.');

        Notification::assertNothingSent();
    }
}
