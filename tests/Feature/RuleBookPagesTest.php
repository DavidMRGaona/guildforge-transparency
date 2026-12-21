<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Http\Middleware\KeepOutOfSearchEngines;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The statutes and the internal rules on the portal: a block that comes first after the
 * introduction, and a page for each with the index of articles, an anchor per article and the
 * published versions to choose from. Only for current members, like the rest of the portal; drafts
 * are only seen in the panel.
 */
final class RuleBookPagesTest extends ModuleTestCase
{
    use CreatesRuleVersions;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private const string STATUTES = "TÍTULO I. GENERAL\nArtículo 1. Nombre.\nSe llama Ejemplo, ver https://example.org.\nArtículo 2. Fines.\nSon fines:\na) Jugar;\nb) Organizar.";

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(new DateTimeImmutable('2027-03-10 12:00:00'));
    }

    public function test_only_members_read_the_pages(): void
    {
        $this->get('/transparencia/estatutos')->assertRedirect(route('login'));

        $this->actingAs(UserModel::factory()->create())->get('/transparencia/normas-de-regimen-interno')
            ->assertForbidden()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Transparency/MembersOnly', false)->missing('book'));

        $this->actingAs(UserModel::factory()->create())->getJson('/transparencia/estatutos')
            ->assertForbidden()
            ->assertJson(['error' => 'members_only']);
    }

    public function test_the_version_in_force_is_shown_with_its_articles(): void
    {
        $id = $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES, 'Estatutos de 2026');
        $this->draft(RuleKind::Statutes, name: 'Borrador secreto');

        $response = $this->actingAs($this->member())->get('/transparencia/estatutos');

        $response->assertOk();
        $response->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Transparency/RuleBook', false)
            ->where('seo.robots', 'noindex, nofollow')
            ->where('book.kind', 'statutes')
            ->where('pageUrl', '/transparencia/estatutos')
            ->where('portalUrl', '/transparencia')
            ->where('book.isDefault', true)
            ->where('book.current.id', $id)
            ->where('book.current.name', 'Estatutos de 2026')
            ->where('book.current.status', 'in_force')
            ->where('book.current.approvedOn', '2026-05-01')
            ->has('book.versions', 1)
            ->has('book.articles', 2)
            ->where('book.articles.0', [
                'anchor' => 'articulo-1',
                'label' => 'Artículo 1',
                'title' => 'Nombre',
                'headings' => ['Título I. GENERAL'],
                'blocks' => [['type' => 'paragraph', 'lines' => [[
                    ['text' => 'Se llama Ejemplo, ver ', 'href' => null],
                    ['text' => 'https://example.org', 'href' => 'https://example.org'],
                    ['text' => '.', 'href' => null],
                ]]]],
            ])
            ->where('book.articles.1.blocks.1.type', 'list')
            ->where('book.articles.1.blocks.1.items.0.marker', 'a)'));
    }

    public function test_the_proposal_and_repealed_versions_can_be_chosen(): void
    {
        $inForce = $this->inForce(RuleKind::Statutes, '2020-06-01');
        $repealed = $this->repealed(RuleKind::Statutes, '2005-03-01', '2020-06-01');
        $proposal = $this->proposed(RuleKind::Statutes, '2027-04-20', "Artículo único. Reforma.\nTexto nuevo.");

        $this->actingAs($this->member())->get('/transparencia/estatutos')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('book.current.id', $inForce)
                // In force first, then the proposal, then repealed ones from the newest
                ->where('book.versions.0.id', $inForce)
                ->where('book.versions.1.id', $proposal)
                ->where('book.versions.2.id', $repealed));

        $this->actingAs($this->member())->get('/transparencia/estatutos?version='.$proposal)
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('book.isDefault', false)
                ->where('book.current.status', 'proposed')
                ->where('book.current.assemblyOn', '2027-04-20')
                ->where('book.articles.0.label', 'Artículo único'));

        $this->actingAs($this->member())->get('/transparencia/estatutos?version='.$repealed)
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('book.current.status', 'repealed')
                ->where('book.current.repealedOn', '2020-06-01'));
    }

    public function test_without_a_version_in_force_the_proposal_is_shown(): void
    {
        $proposal = $this->proposed(RuleKind::InternalRules, '2027-04-20');

        $this->actingAs($this->member())->get('/transparencia/normas-de-regimen-interno')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('book.kind', 'internal_rules')
                ->where('book.isDefault', true)
                ->where('book.current.id', $proposal));
    }

    public function test_without_published_rules_the_page_says_so(): void
    {
        $this->draft(RuleKind::InternalRules);
        $repealed = $this->repealed(RuleKind::InternalRules, '2005-03-01', '2020-06-01');

        $this->actingAs($this->member())->get('/transparencia/normas-de-regimen-interno')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('book.current', null)
                ->where('book.articles', [])
                // Old versions can still be read
                ->where('book.versions.0.id', $repealed));
    }

    public function test_a_draft_another_kind_or_a_malformed_version_is_not_found(): void
    {
        $member = $this->member();
        $draft = $this->draft(RuleKind::Statutes);
        $rules = $this->inForce(RuleKind::InternalRules, '2026-01-01');

        $this->actingAs($member)->get('/transparencia/estatutos?version='.$draft)->assertNotFound();
        $this->actingAs($member)->get('/transparencia/estatutos?version='.$rules)->assertNotFound();
        $this->actingAs($member)->get('/transparencia/estatutos?version=nope')->assertNotFound();
        $this->actingAs($member)->get('/transparencia/estatutos?version[]=x')->assertNotFound();
    }

    public function test_the_portal_shows_the_rules_block_first(): void
    {
        $statutes = $this->draft(RuleKind::Statutes, name: 'Estatutos de 2026');
        app(RuleVersionServiceInterface::class)->bringIntoForce($statutes, new DateTimeImmutable('2026-05-01'), new DateTimeImmutable('2026-07-01'));
        $this->proposed(RuleKind::InternalRules, '2027-04-20');

        $this->actingAs($this->member())->get('/transparencia')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Transparency/Index', false)
                ->where('rules', [
                    [
                        'kind' => 'statutes',
                        'url' => '/transparencia/estatutos',
                        'inForce' => ['name' => 'Estatutos de 2026', 'approvedOn' => '2026-05-01', 'registeredOn' => '2026-07-01', 'copyUrl' => null],
                        'proposal' => null,
                    ],
                    [
                        'kind' => 'internal_rules',
                        'url' => '/transparencia/normas-de-regimen-interno',
                        'inForce' => null,
                        'proposal' => ['assemblyOn' => '2027-04-20'],
                    ],
                ]));
    }

    private function member(): UserModel
    {
        $member = UserModel::factory()->create();
        app(AuthorizationServiceInterface::class)->assignRole($member, AssociationMembershipServiceInterface::DEFAULT_ROLE);

        return $member;
    }
}
