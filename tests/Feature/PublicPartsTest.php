<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Association\Fees\DTOs\CurrentFeeDTO;
use App\Application\Association\Fees\Services\FeeScheduleInterface;
use App\Application\Authorization\Services\AssociationMemberCountInterface;
use App\Application\Profiles\Services\ProfileCardServiceInterface;
use App\Application\Search\Services\SearchIndexerInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Domain\Association\Fees\FeePeriod;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\KeepOutOfSearchEngines;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\BoardRosterInterface;
use Modules\Transparency\Application\Services\DocumentRequestServiceInterface;
use Modules\Transparency\Application\Services\MembershipFiguresInterface;
use Modules\Transparency\Application\Services\PortalAssembliesInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Modules\Transparency\Application\Services\PublishedGrantsInterface;
use Modules\Transparency\Application\Services\RuleBookReaderInterface;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use Modules\Transparency\Tests\Support\CreatesGrants;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\Tests\Support\FakeProfileCards;
use Modules\Transparency\Tests\Support\LooksAsReaders;
use Modules\Transparency\Tests\Support\RecordingSearchIndexer;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Association\Fees\FakesFeeSchedule;
use Tests\Support\Authorization\FakeAssociationMemberCount;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Each association chooses which parts of the portal anybody reads (transparency#62). Every block
 * against everybody who may ask for it: whoever is not a member gets the public blocks and, of the
 * rest, two bare names at most and whether there is more, and nothing tells what those hold.
 */
final class PublicPartsTest extends ModuleTestCase
{
    use CreatesAssemblies;
    use CreatesBoardMembers;
    use CreatesGrants;
    use CreatesRuleVersions;
    use CreatesTransparencyDocuments;
    use FakesFeeSchedule;
    use LooksAsReaders;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    /** What the portal's page carries of the module, whoever asks */
    private const array PROPS = [
        'introduction', 'rules', 'rulesSearchUrl', 'assemblies', 'heldAssemblies', 'association', 'board', 'figures',
        'grants', 'documents', 'documentsSummary', 'documentsUrl', 'documentRequests', 'requestUrl', 'requestLimits',
        'agendaProposals', 'proposalUrl', 'proposalLimits', 'proposalAssembly', 'statutesUrl',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-02-15 12:00:00', 'UTC'));
        Notification::fake();
    }

    /**
     * @return iterable<string, array{PortalBlock, list<string>}> each block that can be public, and what it sends
     */
    public static function publicBlocks(): iterable
    {
        yield 'introduction' => [PortalBlock::Introduction, ['introduction']];
        yield 'statutes' => [PortalBlock::Statutes, ['rules', 'rulesSearchUrl']];
        yield 'internal rules' => [PortalBlock::InternalRules, ['rules', 'rulesSearchUrl']];
        yield 'association' => [PortalBlock::Association, ['association']];
        yield 'board' => [PortalBlock::Board, ['board']];
        yield 'member count' => [PortalBlock::MemberCount, ['figures']];
        yield 'fees' => [PortalBlock::Fees, ['figures']];
        yield 'grants' => [PortalBlock::Grants, ['grants']];
    }

    /**
     * @return iterable<string, array{PortalBlock, list<string>, string}>
     */
    public static function publicBlocksForOutsiders(): iterable
    {
        foreach (self::publicBlocks() as $name => [$block, $props]) {
            foreach (self::outsiders() as $reader => [$who]) {
                yield $name.' for '.$reader => [$block, $props, $who];
            }
        }
    }

    /**
     * @return iterable<string, array{PortalBlock, string}>
     */
    public static function memberBlocksForOutsiders(): iterable
    {
        foreach ([PortalBlock::Assembly, PortalBlock::HeldAssemblies, PortalBlock::Documents, PortalBlock::Requests] as $block) {
            foreach (self::outsiders() as $reader => [$who]) {
                yield $block->value.' for '.$reader => [$block, $who];
            }
        }
    }

    /**
     * @param  list<string>  $props
     */
    #[DataProvider('publicBlocksForOutsiders')]
    public function test_a_public_block_reaches_everybody_and_brings_nothing_else(PortalBlock $block, array $props, string $who): void
    {
        $this->fillThePortal();
        $this->publish($block);
        $this->lookAs($who);

        $response = $this->get('/transparencia')->assertOk();
        $sent = $this->props($response);

        $this->assertSame($props, array_values(array_intersect(self::PROPS, array_keys($sent))));
        $this->assertSame([], array_values(array_diff(array_keys((array) $sent['updates']), [$block->value])));
        $this->assertSame(['assemblies', 'documents'], $sent['membersOnly']['parts']);
        $this->assertStringNotContainsString('Secreto', (string) $response->getContent());
        $this->assertStringNotContainsString('/transparencia/documentos', (string) $response->getContent());
    }

    /**
     * The same portal with nothing written in what is for members answers the very same: neither how
     * much there is nor when it changed can be told from outside.
     *
     * @param  list<string>  $props
     */
    #[DataProvider('publicBlocks')]
    public function test_what_is_for_members_leaves_no_trace_in_the_page_of_a_visitor(PortalBlock $block, array $props): void
    {
        $this->publish($block);
        $empty = $this->props($this->get('/transparencia')->assertOk());
        $this->fillThePortal();
        $full = $this->props($this->get('/transparencia')->assertOk());

        foreach ([...$props, 'updates'] as $prop) {
            unset($empty[$prop], $full[$prop]);
        }
        $this->assertSame($empty['membersOnly'], $full['membersOnly']);
        $this->assertSame(array_intersect_key($empty, array_flip(self::PROPS)), array_intersect_key($full, array_flip(self::PROPS)));
    }

    /**
     * Each part alone for members, so its name is always the one told: it is the same with nothing in
     * the portal and with something in every block.
     */
    public function test_the_name_of_a_part_never_depends_on_what_it_holds(): void
    {
        $settings = ['proposals' => $this->takingProposals($this->forMembersOnly())];

        foreach (PortalBlock::cases() as $block) {
            if ($block !== PortalBlock::Introduction) {
                $settings[$block->value] = $this->forMembersOnly($block);
            }
        }

        $empty = array_map($this->toldToAVisitor(...), $settings);
        $this->fillThePortal();
        $full = array_map($this->toldToAVisitor(...), $settings);

        $this->assertSame($empty, $full);

        foreach ($empty as $part => $told) {
            $this->assertCount(1, $told['parts'], $part);
            $this->assertFalse($told['more'], $part);
        }
    }

    /**
     * Written by hand in the settings row, or by a version that never existed: these are never public.
     * With the rest hidden or public, it is the one part left to name.
     */
    #[DataProvider('memberBlocksForOutsiders')]
    public function test_what_can_never_be_public_stays_the_members_whatever_is_stored(PortalBlock $block, string $who): void
    {
        $this->fillThePortal();
        app(PortalSettingsInterface::class)->save($this->forMembersOnly($block));
        config(['modules.settings.transparency.'.$block->settingKey() => 'public']);
        $this->lookAs($who);

        $sent = $this->props($this->get('/transparencia')->assertOk());

        $this->assertSame(['introduction', 'rules', 'rulesSearchUrl'], array_values(array_intersect(self::PROPS, array_keys($sent))));
        $name = in_array($block, [PortalBlock::Assembly, PortalBlock::HeldAssemblies], true) ? 'assemblies' : $block->value;
        $this->assertSame([$name], $sent['membersOnly']['parts']);
        $this->assertFalse($sent['membersOnly']['more']);
    }

    /**
     * With nothing public the portal answers as it did before there was anything to choose
     */
    #[DataProvider('outsiders')]
    public function test_with_nothing_public_the_portal_answers_as_a_members_page(string $who): void
    {
        $this->fillThePortal();
        $this->lookAs($who);

        foreach (['/transparencia', '/transparencia/estatutos', '/transparencia/normas-de-regimen-interno', '/transparencia/normas/buscar?q=cuotas'] as $url) {
            $this->assertRefused($this->get($url), $who, $url);
        }
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unclear(): iterable
    {
        yield 'missing' => [null];
        yield 'another text' => ['Public'];
        yield 'a yes in words' => ['yes'];
        yield 'a number' => [1];
        yield 'a list' => [['public']];
        yield 'a yes, from before' => [true];
    }

    #[DataProvider('unclear')]
    public function test_only_a_clear_public_opens_a_block(mixed $stored): void
    {
        $this->fillThePortal();

        foreach (PortalBlock::cases() as $block) {
            config(['modules.settings.transparency.'.$block->settingKey() => $stored]);
        }

        $this->get('/transparencia')->assertRedirect(route('login'));
        $this->get('/transparencia/estatutos')->assertRedirect(route('login'));
        $this->lookAs('member');
        $this->assertArrayHasKey('board', $this->props($this->get('/transparencia')->assertOk()));
    }

    public function test_settings_that_cannot_be_read_open_nothing(): void
    {
        $this->publish(...array_column(iterator_to_array(self::publicBlocks(), false), 0));
        $this->get('/transparencia')->assertOk();

        foreach ([null, 'broken'] as $settings) {
            config(['modules.settings.transparency' => $settings]);

            $this->get('/transparencia')->assertRedirect(route('login'));
            $this->get('/transparencia/estatutos')->assertRedirect(route('login'));
            $this->getJson('/transparencia/normas/buscar?q=cuotas')->assertUnauthorized();
        }
    }

    public function test_a_member_reads_the_same_whatever_is_public(): void
    {
        $this->fillThePortal();
        $this->lookAs('member');
        $before = $this->props($this->get('/transparencia')->assertOk());

        $this->publish(...array_column(iterator_to_array(self::publicBlocks(), false), 0));
        $after = $this->props($this->get('/transparencia')->assertOk());

        $this->assertArrayNotHasKey('membersOnly', $after);
        $this->assertSame(
            array_intersect_key($before, array_flip([...self::PROPS, 'updates'])),
            array_intersect_key($after, array_flip([...self::PROPS, 'updates'])),
        );
    }

    public function test_what_is_not_public_is_not_worked_out_for_a_visitor(): void
    {
        $this->publish(PortalBlock::Association);

        foreach ([
            [PortalAssembliesInterface::class, ['nextDay', 'held']],
            [BoardRosterInterface::class, ['current', 'updatedOn']],
            [MembershipFiguresInterface::class, ['today']],
            [PublishedGrantsInterface::class, ['years', 'publicYears']],
            [PublishedDocumentsInterface::class, ['overview']],
            [RuleBookReaderInterface::class, ['summaries', 'publicSummaries', 'book', 'publicBook']],
            [DocumentRequestServiceInterface::class, ['ownRequests']],
        ] as [$service, $methods]) {
            $double = $this->createMock($service);

            foreach ($methods as $method) {
                $double->expects($this->never())->method($method);
            }
            $this->app->instance($service, $double);
        }

        $this->get('/transparencia')->assertOk();
    }

    public function test_the_two_figures_are_chosen_apart(): void
    {
        // What the search stores once the answer is out may ask for both; here it is about the page
        $this->app->instance(SearchIndexerInterface::class, new RecordingSearchIndexer);
        $this->fillThePortal();
        $this->publish(PortalBlock::Fees);
        $count = $this->createMock(AssociationMemberCountInterface::class);
        $count->expects($this->never())->method('current');
        $this->app->instance(AssociationMemberCountInterface::class, $count);

        $sent = $this->props($this->get('/transparencia')->assertOk());
        $this->assertNull($sent['figures']['members']);
        $this->assertNotSame([], $sent['figures']['fees']);

        $this->app->instance(AssociationMemberCountInterface::class, FakeAssociationMemberCount::counted(42));
        $this->publish(PortalBlock::MemberCount);
        $fees = $this->createMock(FeeScheduleInterface::class);
        $fees->expects($this->never())->method('currentFees');
        $this->app->instance(FeeScheduleInterface::class, $fees);

        $sent = $this->props($this->get('/transparencia')->assertOk());
        $this->assertSame(42, $sent['figures']['members']['count']);
        $this->assertSame([], $sent['figures']['fees']);
    }

    /**
     * Hidden before the two were chosen apart, both stay hidden until somebody chooses again
     */
    public function test_figures_hidden_before_stay_hidden(): void
    {
        $this->fillThePortal();
        config(['modules.settings.transparency.show_figures' => false]);
        $this->lookAs('member');

        $this->assertArrayNotHasKey('figures', $this->props($this->get('/transparencia')->assertOk()));
    }

    public function test_the_rules_go_out_one_by_one_without_copy_proposal_or_date(): void
    {
        $statutes = $this->inForce(RuleKind::Statutes, '2020-05-01', name: 'Estatutos de 2020');
        $this->withCopy($statutes);
        $this->proposed(RuleKind::Statutes, '2027-04-20');
        $this->inForce(RuleKind::InternalRules, '2021-05-01', name: 'Secreto');
        $this->publish(PortalBlock::Statutes);

        $response = $this->get('/transparencia')->assertOk();
        $sent = $this->props($response);

        $this->assertSame([[
            'kind' => 'statutes',
            'url' => '/transparencia/estatutos',
            'inForce' => ['name' => 'Estatutos de 2020', 'approvedOn' => '2020-05-01', 'registeredOn' => null, 'copyUrl' => null],
            'proposal' => null,
        ]], $sent['rules']);
        // It would also move with the copy and with the proposal, which are the members'
        $this->assertSame([], (array) $sent['updates']);
        $this->assertSame(['assemblies', 'documents'], $sent['membersOnly']['parts']);
        $this->assertStringNotContainsString('Secreto', (string) $response->getContent());
    }

    #[DataProvider('outsiders')]
    public function test_public_rules_are_read_by_everybody_in_the_version_in_force(string $who): void
    {
        $this->repealed(RuleKind::Statutes, '2010-05-01', '2020-05-01');
        $statutes = $this->inForce(RuleKind::Statutes, '2020-05-01', $this->ruleText(2), 'Estatutos de 2020');
        $this->withCopy($statutes);
        $this->proposed(RuleKind::Statutes, '2027-04-20');
        $this->publish(PortalBlock::Statutes);
        $this->lookAs($who);

        $sent = $this->props($this->get('/transparencia/estatutos')->assertOk());

        $this->assertSame([], $sent['book']['versions']);
        $this->assertSame('Estatutos de 2020', $sent['book']['current']['name']);
        $this->assertNull($sent['book']['current']['copyUrl']);
        $this->assertCount(2, $sent['book']['articles']);
        $this->assertSame('/transparencia/normas/buscar', $sent['searchUrl']);
        $this->assertFalse($sent['forMembers']);

        // The other one is still the members'
        $this->assertRefused($this->get('/transparencia/normas-de-regimen-interno'), $who, 'internal rules');
    }

    /**
     * Asking for a version by its id tells nothing: any of them, one that does not exist and a
     * malformed one get what a page for members gets. A member who is not signed in yet can go on.
     */
    #[DataProvider('outsiders')]
    public function test_asking_for_a_version_is_the_members_whether_it_exists_or_not(string $who): void
    {
        $repealed = $this->repealed(RuleKind::Statutes, '2010-05-01', '2020-05-01');
        $inForce = $this->inForce(RuleKind::Statutes, '2020-05-01');
        $proposal = $this->proposed(RuleKind::Statutes, '2027-04-20');
        $draft = $this->draft(RuleKind::Statutes);
        $this->publish(PortalBlock::Statutes);
        $this->lookAs($who);

        foreach ([$repealed, $inForce, $proposal, $draft, '0198c1f0-0000-7000-8000-000000000000', 'nothing', ''] as $version) {
            $this->assertRefused($this->get('/transparencia/estatutos?version='.$version), $who, $version);
        }
        $this->assertRefused($this->get('/transparencia/estatutos?version[]=x'), $who, 'a list');
    }

    public function test_public_rules_with_none_in_force_do_not_tell_of_a_proposal(): void
    {
        $this->publish(PortalBlock::Statutes);
        $empty = $this->props($this->get('/transparencia/estatutos')->assertOk())['book'];
        $portal = $this->props($this->get('/transparencia')->assertOk())['rules'];

        $this->proposed(RuleKind::Statutes, '2027-04-20');
        $this->repealed(RuleKind::Statutes, '2010-05-01', '2020-05-01');

        $this->assertNull($empty['current']);
        $this->assertSame($empty, $this->props($this->get('/transparencia/estatutos')->assertOk())['book']);
        $this->assertSame($portal, $this->props($this->get('/transparencia')->assertOk())['rules']);
    }

    public function test_grants_go_out_without_their_resolution_nor_a_date_that_would_tell_of_it(): void
    {
        $grant = $this->grant('Ayuntamiento', 2026, 100000);
        $this->publish(PortalBlock::Grants);
        $before = $this->props($this->get('/transparencia')->assertOk());
        $this->assertSame([], (array) $before['updates']);

        $this->travel(3)->days();
        $grant->update(['resolution_document_id' => $this->document(['type' => DocumentType::Other->value])->id]);

        $after = $this->props($this->get('/transparencia')->assertOk());
        $this->assertNull($after['grants'][0]['grants'][0]['resolutionUrl']);
        $this->assertSame($before['grants'], $after['grants']);
        $this->assertSame([], (array) $after['updates']);
    }

    /**
     * An id holds the instant its record was written, which nobody else is told
     */
    #[DataProvider('outsiders')]
    public function test_no_id_of_the_records_goes_out(string $who): void
    {
        $this->fillThePortal();
        $this->publish(...array_column(iterator_to_array(self::publicBlocks(), false), 0));
        $ids = [
            ...GrantModel::query()->pluck('id'),
            ...BoardMemberModel::query()->pluck('id'),
            ...RuleVersionModel::query()->pluck('id'),
        ];
        $this->lookAs($who);

        foreach (['/transparencia', '/transparencia/estatutos', '/transparencia/normas-de-regimen-interno'] as $url) {
            $response = $this->get($url)->assertOk();

            foreach ($ids as $id) {
                $this->assertStringNotContainsString((string) $id, (string) $response->getContent(), $url);
            }
        }
        $this->assertNull($this->props($this->get('/transparencia/estatutos'))['book']['current']['id']);
    }

    /**
     * Whoever looks decides whether the profile of a position is linked; an account that must verify
     * its email looks as nobody
     */
    public function test_the_board_links_a_profile_only_for_whoever_may_see_it(): void
    {
        $this->publish(PortalBlock::Board);
        $linked = UserModel::factory()->create();
        $this->boardMember('Presidencia', 'Ana Ejemplo', ['user_id' => $linked->id]);
        $cards = new FakeProfileCards;
        $this->app->instance(ProfileCardServiceInterface::class, $cards);

        $this->get('/transparencia')->assertOk();
        $this->lookAs('unverified');
        $this->get('/transparencia')->assertOk();
        $account = $this->lookAs('account');
        $this->get('/transparencia')->assertOk();

        $this->assertSame([null, null, $account?->id], array_column($cards->asked, 'viewerId'));
    }

    public function test_the_dates_of_what_is_public_are_sent(): void
    {
        $this->fillThePortal();
        $this->publish(PortalBlock::Introduction, PortalBlock::Association, PortalBlock::Board);

        $this->assertSame(
            ['introduction' => '2027-02-15', 'association' => '2027-02-15', 'board' => '2027-02-15'],
            (array) $this->props($this->get('/transparencia')->assertOk())['updates'],
        );
    }

    /**
     * @return iterable<string, array{string, string}> who asks, and how the page speaks to them
     */
    public static function waysIn(): iterable
    {
        yield 'nobody signed in' => ['visitor', 'visitor'];
        yield 'not a member' => ['account', 'account'];
        yield 'a former member' => ['former', 'account'];
        yield 'an email to verify' => ['unverified', 'unverified'];
        yield 'nobody can tell' => ['unknown', 'account'];
    }

    /**
     * @return iterable<string, array{string, string, list<PortalBlock>, list<string>, bool}> each of them with none, one, two and more parts for members
     */
    public static function partsForMembers(): iterable
    {
        $parts = [
            'none' => [[], [], false],
            'one' => [[PortalBlock::Board], ['board'], false],
            'two' => [[PortalBlock::Board, PortalBlock::Documents], ['documents', 'board'], false],
            'more' => [[PortalBlock::Statutes, PortalBlock::Board, PortalBlock::HeldAssemblies, PortalBlock::Documents], ['assemblies', 'documents'], true],
        ];

        foreach (self::waysIn() as $name => [$who, $reader]) {
            foreach ($parts as $howMany => $expected) {
                yield $howMany.' for '.$name => [$who, $reader, ...$expected];
            }
        }
    }

    /**
     * @param  list<PortalBlock>  $blocks
     * @param  list<string>  $named
     */
    #[DataProvider('partsForMembers')]
    public function test_the_page_names_two_parts_for_members_at_most_and_how_to_get_in(string $who, string $reader, array $blocks, array $named, bool $more): void
    {
        app(PortalSettingsInterface::class)->save($this->forMembersOnly(...$blocks));
        $this->lookAs($who);

        $this->assertSame([
            'parts' => $named,
            'more' => $more,
            'reader' => $reader,
            'url' => match ($reader) {
                'visitor' => '/transparencia/entrar',
                'unverified' => route('verification.notice', absolute: false),
                default => null,
            },
        ], $this->props($this->get('/transparencia')->assertOk())['membersOnly']);
    }

    public function test_taking_proposals_is_a_part_for_members_too(): void
    {
        app(PortalSettingsInterface::class)->save($this->takingProposals($this->forMembersOnly(PortalBlock::Fees)));

        $membersOnly = $this->props($this->get('/transparencia')->assertOk())['membersOnly'];

        $this->assertSame(['fees', 'proposals'], $membersOnly['parts']);
        $this->assertFalse($membersOnly['more']);
    }

    public function test_signing_in_from_the_portal_leads_back_to_it(): void
    {
        $this->get('/transparencia/entrar')->assertRedirect(route('login'));
        $this->assertSame(url('/transparencia/entrar'), session('url.intended'));

        $this->lookAs('member');
        $this->get('/transparencia/entrar')->assertRedirect(route('transparency.index'));
    }

    /**
     * Turning a page of one's own lists is a member's thing, also after the session is over
     */
    #[DataProvider('outsiders')]
    public function test_the_lists_of_a_member_are_never_worked_out_for_anybody_else(string $who): void
    {
        $this->publish(PortalBlock::Introduction);
        $this->lookAs($who);
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => $this->assetVersion(), 'X-Inertia-Partial-Component' => 'Transparency/Index'];

        foreach (['documentRequests', 'agendaProposals'] as $list) {
            $this->assertRefused($this->get('/transparencia', [...$headers, 'X-Inertia-Partial-Data' => $list]), $who, $list, inertia: true);
        }
    }

    /**
     * Files, the calendar and whatever is sent to the board are the members', whatever is public
     */
    #[DataProvider('outsiders')]
    public function test_everything_else_stays_the_members(string $who): void
    {
        $document = $this->document();
        $assembly = $this->assembly();
        $statutes = $this->inForce(RuleKind::Statutes, '2020-05-01');
        $this->withCopy($statutes);
        $this->publish(...array_column(iterator_to_array(self::publicBlocks(), false), 0));
        $this->lookAs($who);

        foreach ([
            '/transparencia/documentos',
            '/transparencia/documentos/'.$document->id,
            '/transparencia/normas/'.$statutes.'/copia',
            '/transparencia/asambleas/'.$assembly->id.'/calendario.ics',
        ] as $url) {
            $this->assertRefused($this->get($url), $who, $url);
        }
        // Refused before by the impersonation itself
        if ($who !== 'impersonated') {
            $this->assertRefused($this->post('/transparencia/solicitudes', ['document' => 'Un acta']), $who, 'requests');
            $this->assertRefused($this->post('/transparencia/propuestas', ['point' => 'Mesas', 'reason' => 'Faltan']), $who, 'proposals');
        }
    }

    public function test_maintenance_closes_the_public_parts_too(): void
    {
        $this->publish(PortalBlock::Introduction, PortalBlock::Statutes);
        app(SettingsServiceInterface::class)->set('maintenance_enabled', '1');

        $this->get('/transparencia')->assertServiceUnavailable();
        $this->get('/transparencia/estatutos')->assertServiceUnavailable();
    }

    public function test_search_engines_stay_out_until_the_board_lets_them_in(): void
    {
        $this->inForce(RuleKind::Statutes, '2020-05-01');
        $this->publish(PortalBlock::Statutes);

        foreach (['/transparencia', '/transparencia/estatutos'] as $url) {
            $this->assertKeptOut($this->get($url)->assertOk());
        }

        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(public: [PortalBlock::Statutes], letsSearchEnginesIn: true));

        foreach (['/transparencia', '/transparencia/estatutos'] as $url) {
            $response = $this->get($url)->assertOk();
            $response->assertHeaderMissing('X-Robots-Tag');
            $this->assertStringNotContainsString('noindex', (string) $this->props($response)['seo']['robots']);
        }
        // What is not a public page keeps them out
        foreach (['/transparencia/normas-de-regimen-interno', '/transparencia/estatutos?version=x', '/transparencia/normas/buscar?q=cuotas', '/transparencia/entrar', '/transparencia/documentos'] as $url) {
            $this->get($url)->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);
        }

        $this->lookAs('member');
        $this->assertKeptOut($this->get('/transparencia')->assertOk());
    }

    public function test_letting_search_engines_in_opens_nothing_by_itself(): void
    {
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(letsSearchEnginesIn: true));

        $this->get('/transparencia')->assertRedirect(route('login'))->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);
    }

    public function test_changing_who_sees_a_block_tells_nobody(): void
    {
        $this->member();
        $this->fillThePortal();
        // What was published while filling it was told already
        Notification::fake();
        $announcements = DB::table('transparency_announcements')->count();
        $this->publish(...array_column(iterator_to_array(self::publicBlocks(), false), 0));
        $this->publish();

        Notification::assertNothingSent();
        $this->assertSame($announcements, DB::table('transparency_announcements')->count());
    }

    private function publish(PortalBlock ...$blocks): void
    {
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(
            introduction: 'Hola',
            scope: 'Nacional',
            public: array_values($blocks),
        ));
    }

    /** Something in every block. What only members read says «Secreto» wherever it can */
    private function fillThePortal(): void
    {
        $this->app->instance(AssociationMemberCountInterface::class, FakeAssociationMemberCount::counted(42));
        $this->fakeFeeSchedule([new CurrentFeeDTO('Cuota ordinaria', 2550, 'EUR', FeePeriod::CalendarYear)]);
        app(SettingsServiceInterface::class)->set('legal_entity_name', 'Asociación Lúdica de Ejemplo');
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(
            introduction: 'Hola',
            scope: 'Nacional',
            public: app(PortalSettingsInterface::class)->current()->public,
        ));
        $this->withCopy($this->inForce(RuleKind::Statutes, '2020-05-01', name: 'Estatutos de 2020'));
        $this->proposed(RuleKind::Statutes, '2027-04-20', $this->ruleText(1, 'Secreto'));
        $this->inForce(RuleKind::InternalRules, '2021-05-01', name: 'Normas de 2021');
        $this->assembly(['agenda' => ['Secreto de la próxima']]);
        $held = $this->assembly(['held_at' => '2026-03-01 18:00:00', 'status' => AssemblyStatus::Held->value, 'agenda' => ['Secreto de la anterior']]);
        $this->boardMember('Presidencia', 'Ana Ejemplo');
        $resolution = $this->document(['title' => 'Secreto de la resolución', 'type' => DocumentType::Other->value]);
        $this->grant('Ayuntamiento', 2026, 100000, ['resolution_document_id' => $resolution->id]);
        $this->document(['title' => 'Secreto del acta', 'assembly_id' => $held->id]);
    }

    /** Without it Inertia answers 409, for the page to load again */
    private function assetVersion(): string
    {
        return (string) app(HandleInertiaRequests::class)->version(request());
    }

    /**
     * What a visitor is told of the parts for members, with these settings
     *
     * @return array{parts: list<string>, more: bool, reader: string, url: string|null}
     */
    private function toldToAVisitor(PortalSettingsDTO $settings): array
    {
        app(PortalSettingsInterface::class)->save($settings);

        return $this->props($this->get('/transparencia')->assertOk())['membersOnly'];
    }

    /** The settings with these parts for members, and the rest hidden or, those never hidden, public */
    private function forMembersOnly(PortalBlock ...$blocks): PortalSettingsDTO
    {
        $public = [PortalBlock::Introduction, PortalBlock::Statutes, PortalBlock::InternalRules];
        $rest = array_filter(PortalBlock::cases(), static fn (PortalBlock $block): bool => ! in_array($block, $blocks, true));

        return new PortalSettingsDTO(
            introduction: 'Hola',
            hidden: array_values(array_filter($rest, static fn (PortalBlock $block): bool => ! in_array($block, $public, true))),
            public: array_values(array_filter($rest, static fn (PortalBlock $block): bool => in_array($block, $public, true))),
        );
    }

    private function takingProposals(PortalSettingsDTO $settings): PortalSettingsDTO
    {
        return new PortalSettingsDTO(
            introduction: $settings->introduction,
            hidden: $settings->hidden,
            takesAgendaProposals: true,
            public: $settings->public,
        );
    }

    /** As if its PDF had been attached: what the portal offers is worked out from the path alone */
    private function withCopy(string $versionId): void
    {
        RuleVersionModel::query()->findOrFail($versionId)->forceFill(['copy_path' => 'transparency/rules/copy', 'copy_bytes' => 10])->save();
    }

    /**
     * What each of them gets from a page for members
     *
     * @param  TestResponse<Response>  $response
     */
    private function assertRefused(TestResponse $response, string $who, string $what, bool $inertia = false): void
    {
        $where = $who.': '.$what;

        if ($who === 'visitor' || $who === 'unverified') {
            $this->assertSame(302, $response->getStatusCode(), $where);
            $response->assertRedirect(route($who === 'visitor' ? 'login' : 'verification.notice'));

            return;
        }

        $this->assertSame(403, $response->getStatusCode(), $where);
        $component = $inertia ? $response->json('component') : $response->inertiaPage()['component'];
        $this->assertSame('Transparency/MembersOnly', $component, $where);
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function assertKeptOut(TestResponse $response): void
    {
        $response->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);
        $this->assertSame('noindex, nofollow', $this->props($response)['seo']['robots']);
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>
     */
    private function props(TestResponse $response): array
    {
        $props = $response->inertiaProps();
        $this->assertIsArray($props);

        return $props;
    }
}
