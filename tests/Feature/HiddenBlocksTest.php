<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Association\Fees\DTOs\CurrentFeeDTO;
use App\Application\Association\Fees\Services\FeeScheduleInterface;
use App\Application\Authorization\Services\AssociationMemberCountInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Domain\Association\Fees\FeePeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\AssociationFactsInterface;
use Modules\Transparency\Application\Services\BoardRosterInterface;
use Modules\Transparency\Application\Services\DocumentRequestServiceInterface;
use Modules\Transparency\Application\Services\PortalAssembliesInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Modules\Transparency\Application\Services\PublishedGrantsInterface;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use Modules\Transparency\Tests\Support\CreatesGrants;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\TransparencyServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Association\Fees\FakesFeeSchedule;
use Tests\Support\Authorization\FakeAssociationMemberCount;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Blocks hidden in the settings: neither worked out nor sent. Hiding is presentation only, so
 * published documents still open from their address and from the blocks that link them; the one
 * exception is «Preguntar a la junta», which the server stops taking.
 */
final class HiddenBlocksTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesAssemblies;
    use CreatesBoardMembers;
    use CreatesGrants;
    use CreatesRuleVersions;
    use CreatesTransparencyDocuments;
    use FakesFeeSchedule;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-02-15 12:00:00', 'UTC'));
    }

    /**
     * @return iterable<string, array{PortalBlock, list<string>}>
     */
    public static function blocks(): iterable
    {
        yield 'introduction' => [PortalBlock::Introduction, ['introduction']];
        yield 'assembly' => [PortalBlock::Assembly, ['assemblies']];
        yield 'held assemblies' => [PortalBlock::HeldAssemblies, ['heldAssemblies']];
        yield 'association' => [PortalBlock::Association, ['association']];
        yield 'board' => [PortalBlock::Board, ['board']];
        yield 'grants' => [PortalBlock::Grants, ['grants']];
        yield 'documents' => [PortalBlock::Documents, ['documents']];
        yield 'requests' => [PortalBlock::Requests, ['documentRequests', 'requestUrl', 'requestLimits']];
    }

    /**
     * @param  list<string>  $props
     */
    #[DataProvider('blocks')]
    public function test_a_hidden_block_does_not_travel_and_the_others_do(PortalBlock $hidden, array $props): void
    {
        $this->fillThePortal();
        $member = $this->member();
        $all = array_merge(...array_column(iterator_to_array(self::blocks()), 1));

        $this->actingAs($member)->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page->hasAll([...$all, 'figures', 'rules', 'rulesSearchUrl']));

        $this->hide($hidden);

        $this->actingAs($member)->get('/transparencia')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->missingAll([...$props, 'updates.'.$hidden->value])
            ->hasAll([...array_values(array_diff($all, $props)), 'figures', 'rules']));
    }

    /**
     * Drawn as one block, each with a setting of its own: hiding one leaves the other
     */
    public function test_hiding_one_of_the_figures_leaves_the_other(): void
    {
        $this->fillThePortal();
        $member = $this->member();
        $this->actingAs($member)->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->where('figures.members.count', 42)
            ->has('figures.fees', 1));

        $this->hide(PortalBlock::MemberCount);
        $this->actingAs($member)->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->where('figures.members', null)
            ->where('figures.fees.0.label', 'Cuota ordinaria'));

        $this->hide(PortalBlock::Fees);
        $this->actingAs($member)->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->where('figures.members.count', 42)
            ->where('figures.fees', []));
    }

    public function test_every_block_can_be_hidden_but_the_rules(): void
    {
        $this->fillThePortal();
        $this->hide(...PortalBlock::cases());

        $this->actingAs($this->member())->get('/transparencia')->assertOk()->assertInertia(function (Assert $page): void {
            $page->has('rules', 2)->has('rulesSearchUrl');
            $props = array_keys($page->toArray()['props']);

            $this->assertSame([], array_values(array_intersect($props, [
                'introduction', 'assemblies', 'heldAssemblies', 'association', 'board', 'figures', 'grants', 'documents', 'documentRequests', 'requestUrl', 'requestLimits',
            ])));
            $page->where('updates', ['rules' => '2027-02-15']);
        });
    }

    public function test_a_hidden_block_is_not_worked_out(): void
    {
        $this->hide(...PortalBlock::cases());
        $member = $this->member();

        foreach ([
            [PortalAssembliesInterface::class, 'nextDay'],
            [PortalAssembliesInterface::class, 'held'],
            [AssociationFactsInterface::class, 'forMembers'],
            [BoardRosterInterface::class, 'current'],
            [AssociationMemberCountInterface::class, 'current'],
            [FeeScheduleInterface::class, 'currentFees'],
            [PublishedGrantsInterface::class, 'years'],
            [PublishedDocumentsInterface::class, 'overview'],
        ] as [$service, $method]) {
            $double = $this->createMock($service);
            $double->expects($this->never())->method($method);
            $this->app->instance($service, $double);
        }

        $this->actingAs($member)->get('/transparencia')->assertOk();
    }

    public function test_published_documents_still_open_and_stay_linked_from_other_blocks(): void
    {
        $notice = $this->document(['title' => 'Convocatoria de marzo', 'type' => DocumentType::Notices->value]);
        $resolution = $this->document(['title' => 'Resolución', 'type' => DocumentType::Other->value]);
        $this->assembly(['notice_document_id' => $notice->id]);
        $this->grant('Ayuntamiento', 2026, 100000, ['resolution_document_id' => $resolution->id]);
        $held = $this->assembly(['held_at' => '2026-03-01 18:00:00', 'status' => AssemblyStatus::Held->value]);
        $minutes = $this->document(['assembly_id' => $held->id]);
        $this->hide(PortalBlock::Documents);
        $member = $this->member();

        $this->actingAs($member)->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->missing('documents')
            ->where('assemblies.0.notice.url', '/transparencia/documentos/'.$notice->id)
            ->where('heldAssemblies.latest.minutes.0.url', '/transparencia/documentos/'.$minutes->id)
            ->where('grants.0.grants.0.resolutionUrl', '/transparencia/documentos/'.$resolution->id));
        $this->actingAs($member)->get('/transparencia/documentos/'.$notice->id)->assertOk();
    }

    public function test_with_the_requests_hidden_the_server_takes_none_and_uses_up_no_attempt(): void
    {
        Notification::fake();
        $this->hide(PortalBlock::Requests);
        $member = $this->member();
        $asked = ['document' => 'Acta de 2024', 'purpose' => 'Leerla'];

        $this->actingAs($member)->post('/transparencia/solicitudes', $asked)
            ->assertRedirect(route('transparency.index'))
            // An error, so the page keeps what was written and says it was not sent
            ->assertSessionHasErrors(['closed' => __('transparency::messages.requests.closed')])
            ->assertSessionMissing('success');
        $this->actingAs($member)->postJson('/transparencia/solicitudes', $asked)
            ->assertForbidden()
            ->assertJson(['error' => 'requests_closed']);

        for ($attempt = 0; $attempt < TransparencyServiceProvider::REQUESTS_PER_HOUR; $attempt++) {
            $this->actingAs($member)->post('/transparencia/solicitudes', $asked);
        }

        $this->assertSame(0, DocumentRequestModel::query()->count());
        Notification::assertNothingSent();

        // None of those counted: once it is offered again the member can ask at once
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO);
        $this->actingAs($member)->post('/transparencia/solicitudes', $asked)->assertSessionHas('success');
        $this->assertSame(1, DocumentRequestModel::query()->count());
    }

    public function test_with_the_requests_hidden_a_non_member_still_gets_the_members_page(): void
    {
        $this->hide(PortalBlock::Requests);

        $this->actingAs($this->panelAccountWith([]))->post('/transparencia/solicitudes', ['document' => 'x', 'purpose' => 'y'])
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Transparency/MembersOnly', false));
    }

    /**
     * What a member already asked, and the board's answer, stay readable: hiding the block stops new
     * requests, it takes nobody's answer away.
     */
    public function test_with_the_requests_hidden_a_member_still_reads_the_ones_already_made(): void
    {
        Notification::fake();
        $asked = $this->member();
        app(DocumentRequestServiceInterface::class)->submit($asked->id, 'Acta de 2024', 'Leerla');
        $this->hide(PortalBlock::Requests);

        $this->actingAs($asked)->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->has('documentRequests.items', 1)
            ->where('documentRequests.items.0.document', 'Acta de 2024')
            ->missing('requestUrl')
            ->missing('requestLimits'));
        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->missing('documentRequests'));
    }

    private function fillThePortal(): void
    {
        $this->app->instance(AssociationMemberCountInterface::class, FakeAssociationMemberCount::counted(42));
        $this->fakeFeeSchedule([new CurrentFeeDTO('Cuota ordinaria', 2550, 'EUR', FeePeriod::CalendarYear)]);
        app(SettingsServiceInterface::class)->set('legal_entity_name', 'Asociación Lúdica de Ejemplo');
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(introduction: 'Hola'));
        $this->inForce(RuleKind::Statutes, '2020-05-01');
        $this->assembly();
        $this->assembly(['held_at' => '2026-03-01 18:00:00', 'status' => AssemblyStatus::Held->value]);
        $this->boardMember('Presidencia', 'Ana Ejemplo');
        $this->grant('Ayuntamiento', 2026, 100000);
        $this->document();
    }

    private function hide(PortalBlock ...$blocks): void
    {
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(introduction: 'Hola', hidden: array_values($blocks)));
    }
}
