<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Knowledge;

use App\Application\Knowledge\DTOs\Response\KnowledgeSearchHitDTO;
use App\Application\Knowledge\Services\KnowledgeQueryServiceInterface;
use App\Domain\Knowledge\Enums\GuideAudience;
use App\Domain\Knowledge\ValueObjects\GuideId;
use App\Filament\Pages\KnowledgeBasePage;
use App\Filament\Resources\BaseResource;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Filament\Pages\TransparencySettings;
use Modules\Transparency\Filament\Resources\AgendaProposalResource;
use Modules\Transparency\Filament\Resources\AgendaProposalResource\Pages\ListAgendaProposals;
use Modules\Transparency\Filament\Resources\AssemblyResource;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\CreateAssembly;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\EditAssembly;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\ListAssemblies;
use Modules\Transparency\Filament\Resources\BoardMemberResource;
use Modules\Transparency\Filament\Resources\BoardMemberResource\Pages\CreateBoardMember;
use Modules\Transparency\Filament\Resources\BoardMemberResource\Pages\EditBoardMember;
use Modules\Transparency\Filament\Resources\BoardMemberResource\Pages\ListBoardMembers;
use Modules\Transparency\Filament\Resources\DocumentRequestResource;
use Modules\Transparency\Filament\Resources\DocumentRequestResource\Pages\ListDocumentRequests;
use Modules\Transparency\Filament\Resources\DocumentTypeResource;
use Modules\Transparency\Filament\Resources\DocumentTypeResource\Pages\ListDocumentTypes;
use Modules\Transparency\Filament\Resources\GrantResource;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\CreateGrant;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\EditGrant;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\ListGrants;
use Modules\Transparency\Filament\Resources\RuleVersionResource;
use Modules\Transparency\Filament\Resources\RuleVersionResource\Pages\CreateRuleVersion;
use Modules\Transparency\Filament\Resources\RuleVersionResource\Pages\EditRuleVersion;
use Modules\Transparency\Filament\Resources\RuleVersionResource\Pages\ListRuleVersions;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\CreateTransparencyDocument;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\EditTransparencyDocument;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\ListTransparencyDocuments;
use Modules\Transparency\Tests\Support\ActsWithTransparencyPermissions;
use Modules\Transparency\Tests\Support\BuildsMembers;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use Modules\Transparency\Tests\Support\CreatesGrants;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Who sees each of the module's guides, and the help button on its panel pages.
 */
final class TransparencyGuidesTest extends ModuleTestCase
{
    use ActsWithTransparencyPermissions;
    use BuildsMembers;
    use CreatesAssemblies;
    use CreatesBoardMembers;
    use CreatesGrants;
    use CreatesRuleVersions;
    use CreatesTransparencyDocuments;
    use InteractsWithModulePanel;

    /** For whoever manages the portal */
    private const array PANEL_GUIDES = [
        'transparency.panel.assemblies',
        'transparency.panel.board',
        'transparency.panel.document-types',
        'transparency.panel.documents',
        'transparency.panel.grants',
        'transparency.panel.member-notices',
        'transparency.panel.minutes',
        'transparency.panel.overview',
        'transparency.panel.proposals',
        'transparency.panel.requests',
        'transparency.panel.rules',
        'transparency.panel.settings',
    ];

    /** For members of the association */
    private const array SITE_GUIDES = [
        'transparency.site.agenda-proposals',
        'transparency.site.notices',
        'transparency.site.portal',
        'transparency.site.request-documents',
        'transparency.site.rules',
    ];

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([
            TransparencyDocumentResource::class,
            DocumentTypeResource::class,
            RuleVersionResource::class,
            BoardMemberResource::class,
            AssemblyResource::class,
            GrantResource::class,
            DocumentRequestResource::class,
            AgendaProposalResource::class,
        ], [TransparencySettings::class]);
        $this->artisanCommand('knowledge:sync')->assertSuccessful()->run();
    }

    public function test_the_panel_guides_are_for_whoever_manages_the_portal(): void
    {
        $manager = $this->userWith(TransparencyPermissions::MANAGE);

        $this->assertSame(self::PANEL_GUIDES, $this->visibleGuides($manager, GuideAudience::Panel));
        $this->assertSame([], $this->visibleGuides($this->userWith(), GuideAudience::Panel));
        foreach (self::PANEL_GUIDES as $id) {
            $this->assertRendersCleanly($manager, GuideAudience::Panel, $id);
        }
    }

    public function test_the_site_guides_are_for_members_only(): void
    {
        $member = $this->member();

        $this->assertSame(self::SITE_GUIDES, $this->visibleGuides($member, GuideAudience::Site));
        // Managing the portal does not open it: reading it takes being a member
        $this->assertSame([], $this->visibleGuides($this->userWith(TransparencyPermissions::MANAGE), GuideAudience::Site));
        foreach (self::SITE_GUIDES as $id) {
            $this->assertRendersCleanly($member, GuideAudience::Site, $id);
        }
    }

    public function test_the_help_search_finds_the_site_guides_for_members_only(): void
    {
        $this->assertContains('transparency.site.portal', $this->foundBy($this->member()));
        $this->assertSame([], $this->foundBy($this->userWith()));
        $this->assertSame([], $this->foundBy($this->userWith(TransparencyPermissions::MANAGE)));
    }

    public function test_the_guides_sit_in_the_categories_of_the_core(): void
    {
        $manager = $this->manager();

        foreach (self::PANEL_GUIDES as $id) {
            $this->assertSame('association', $this->queries()->guide($manager, GuideAudience::Panel, GuideId::fromString($id))?->category->id, $id);
        }

        foreach (self::SITE_GUIDES as $id) {
            $this->assertSame('membership', $this->queries()->guide($manager, GuideAudience::Site, GuideId::fromString($id))?->category->id, $id);
        }
    }

    public function test_the_panel_pages_open_their_guide(): void
    {
        $this->actingAs($this->userWith(TransparencyPermissions::MANAGE));

        $pages = [
            [ListTransparencyDocuments::class, [], 'transparency.panel.documents'],
            [CreateTransparencyDocument::class, [], 'transparency.panel.documents'],
            [EditTransparencyDocument::class, ['record' => $this->document(['type' => DocumentType::Budget->value])->getRouteKey()], 'transparency.panel.documents'],
            [EditTransparencyDocument::class, ['record' => $this->document(['type' => DocumentType::Minutes->value])->getRouteKey()], 'transparency.panel.minutes'],
            [ListDocumentTypes::class, [], 'transparency.panel.document-types'],
            [ListRuleVersions::class, [], 'transparency.panel.rules'],
            [CreateRuleVersion::class, [], 'transparency.panel.rules'],
            [EditRuleVersion::class, ['record' => $this->draft(RuleKind::Statutes)], 'transparency.panel.rules'],
            [ListBoardMembers::class, [], 'transparency.panel.board'],
            [CreateBoardMember::class, [], 'transparency.panel.board'],
            [EditBoardMember::class, ['record' => $this->boardMember('Presidencia', 'Ana Ejemplo')->getRouteKey()], 'transparency.panel.board'],
            [ListAssemblies::class, [], 'transparency.panel.assemblies'],
            [CreateAssembly::class, [], 'transparency.panel.assemblies'],
            [EditAssembly::class, ['record' => $this->assembly()->getRouteKey()], 'transparency.panel.assemblies'],
            [ListGrants::class, [], 'transparency.panel.grants'],
            [CreateGrant::class, [], 'transparency.panel.grants'],
            [EditGrant::class, ['record' => $this->grant('Ayuntamiento', 2026, 100_000)->getRouteKey()], 'transparency.panel.grants'],
            [ListDocumentRequests::class, [], 'transparency.panel.requests'],
            [ListAgendaProposals::class, [], 'transparency.panel.proposals'],
            [TransparencySettings::class, [], 'transparency.panel.settings'],
        ];

        // A page added without its row here, and so maybe without its button, is caught
        $this->assertEqualsCanonicalizing($this->everyPanelPage(), array_values(array_unique(array_column($pages, 0))));

        foreach ($pages as [$page, $parameters, $guide]) {
            Livewire::test($page, $parameters)
                ->assertActionVisible('contextualHelp')
                ->assertActionHasUrl('contextualHelp', KnowledgeBasePage::getUrl(['guia' => $guide]));
        }
    }

    /**
     * The pages of every resource in the folder the core discovers them from, and the module's own
     *
     * @return list<string>
     */
    private function everyPanelPage(): array
    {
        $pages = [TransparencySettings::class];
        $files = glob(dirname(__DIR__, 3).'/src/Filament/Resources/*Resource.php');
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            /** @var class-string<BaseResource> $resource */
            $resource = 'Modules\\Transparency\\Filament\\Resources\\'.basename($file, '.php');

            foreach ($resource::getPages() as $page) {
                $pages[] = $page->getPage();
            }
        }

        return $pages;
    }

    /**
     * @return list<string>
     */
    private function foundBy(UserModel $user): array
    {
        $ids = array_map(
            static fn (KnowledgeSearchHitDTO $hit): string => $hit->id,
            $this->queries()->search($user, GuideAudience::Site, 'transparencia', 20),
        );

        return array_values(array_filter($ids, static fn (string $id): bool => str_starts_with($id, 'transparency.')));
    }

    private function assertRendersCleanly(UserModel $user, GuideAudience $audience, string $id): void
    {
        $guide = $this->queries()->guide($user, $audience, GuideId::fromString($id));
        $this->assertNotNull($guide, $id);
        $this->assertStringNotContainsString('[[', $guide->html, $id);
        $this->assertStringNotContainsString('{{', $guide->html, $id);
        $this->assertStringNotContainsString('[!', $guide->html, $id);
    }

    /**
     * @return list<string>
     */
    private function visibleGuides(UserModel $user, GuideAudience $audience): array
    {
        $ids = array_values(array_filter(
            $this->queries()->visibleIds($user, $audience),
            static fn (string $id): bool => str_starts_with($id, 'transparency.'),
        ));
        sort($ids);

        return $ids;
    }

    private function queries(): KnowledgeQueryServiceInterface
    {
        return $this->app->make(KnowledgeQueryServiceInterface::class);
    }
}
