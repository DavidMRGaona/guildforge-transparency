<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Filament\Clusters\SettingsCluster;
use App\Filament\Pages\Settings\LegalPagesSettings;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\PermissionModel;
use App\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\BoardPay;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\ValueObjects\AssociationDetails;
use Modules\Transparency\Domain\ValueObjects\Introduction;
use Modules\Transparency\Filament\Pages\TransparencySettings;
use Modules\Transparency\TransparencyServiceProvider;
use RuntimeException;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Sistema → Configuración → Transparencia»: the portal's settings, behind the module's own
 * permission (core#666): which blocks are shown, the introduction and what is written about the
 * association, with the facts that come from the site's legal texts shown read-only.
 */
final class TransparencySettingsPageTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    /** Whether reading the module's settings row fails */
    private bool $broken = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([], [TransparencySettings::class]);
    }

    public function test_the_provider_declares_the_cluster_page_and_registers_it(): void
    {
        $provider = new TransparencyServiceProvider(app());

        $this->assertSame(TransparencySettings::class, $provider->getSettingsPage());
        $this->assertContains(TransparencySettings::class, $provider->registerFilamentPages());
        $this->assertSame(SettingsCluster::class, TransparencySettings::getCluster());
        $this->assertSame(185, TransparencySettings::getNavigationSort());
        $this->assertSame('Transparencia', TransparencySettings::getNavigationLabel());
        $this->assertSame([], $provider->getSettingsSchema());
    }

    public function test_modules_configure_alone_is_not_enough(): void
    {
        $this->actingAs($this->panelAccountWith(['modules.configure']));

        $this->assertFalse(TransparencySettings::canAccess());
        Livewire::test(TransparencySettings::class)->assertForbidden();
    }

    public function test_the_module_permission_opens_the_page(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));

        $this->assertTrue(TransparencySettings::canAccess());
        Livewire::test(TransparencySettings::class)->assertOk();
    }

    public function test_saving_without_the_module_permission_is_refused(): void
    {
        $this->actingAsPanelAdmin();
        $page = Livewire::test(TransparencySettings::class);

        $this->actingAs($this->panelAccountWith(['modules.configure']));

        $page->call('save')->assertForbidden();
    }

    public function test_the_introduction_is_saved_in_the_module_settings_row_and_shown_again(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));

        Livewire::test(TransparencySettings::class)
            ->fillForm(['introduction' => "  Rendimos cuentas.\r\n\r\nPregunta a la junta.  "])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $stored = json_decode((string) app(SettingsServiceInterface::class)->get('module_settings:transparency'), true);
        $this->assertSame("Rendimos cuentas.\n\nPregunta a la junta.", $stored['introduction']);
        $this->assertSame("Rendimos cuentas.\n\nPregunta a la junta.", app(PortalSettingsInterface::class)->introduction()->text);

        Livewire::test(TransparencySettings::class)->assertSchemaStateSet(['introduction' => "Rendimos cuentas.\n\nPregunta a la junta."]);
    }

    /**
     * Plain text, never HTML: what was written is kept as written (and drawn as text by the
     * portal), so a tag is never interpreted anywhere. Invisible characters that could disguise
     * a link are dropped.
     */
    public function test_the_introduction_is_kept_as_plain_text(): void
    {
        $this->actingAsPanelAdmin();

        Livewire::test(TransparencySettings::class)
            ->fillForm(['introduction' => "<b>Hola</b>\u{202E} <script>alert(1)</script>"])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('<b>Hola</b> <script>alert(1)</script>', app(PortalSettingsInterface::class)->introduction()->text);
    }

    public function test_an_introduction_longer_than_the_limit_is_refused(): void
    {
        $this->actingAsPanelAdmin();

        Livewire::test(TransparencySettings::class)
            ->fillForm(['introduction' => str_repeat('a', Introduction::MAX_LENGTH + 1)])
            ->call('save')
            ->assertHasFormErrors(['introduction' => 'max']);

        $this->assertSame('', app(PortalSettingsInterface::class)->introduction()->text);
    }

    public function test_an_empty_introduction_is_saved_as_empty(): void
    {
        $this->actingAsPanelAdmin();
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(introduction: 'Antes'));

        Livewire::test(TransparencySettings::class)
            ->fillForm(['introduction' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('', app(PortalSettingsInterface::class)->introduction()->text);
    }

    public function test_the_page_opens_with_every_block_shown_and_what_was_saved(): void
    {
        $this->actingAsPanelAdmin();
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(
            introduction: 'Hola',
            foundedOn: '1998-04-23',
            scope: 'Nacional',
            purposes: 'Jugar en compañía.',
            boardPay: BoardPay::Paid,
            hidden: [PortalBlock::Grants],
        ));

        Livewire::test(TransparencySettings::class)->assertSchemaStateSet([
            'introduction' => 'Hola',
            'association_founded_on' => '1998-04-23',
            'association_scope' => 'Nacional',
            'association_purposes' => 'Jugar en compañía.',
            'association_board_pay' => 'paid',
            'show_grants' => false,
            'show_board' => true,
            'show_requests' => true,
        ]);
    }

    public function test_blocks_and_association_details_are_saved(): void
    {
        $this->actingAsPanelAdmin();

        Livewire::test(TransparencySettings::class)
            ->fillForm([
                'association_founded_on' => '1998-04-23',
                'association_scope' => 'Autonómico',
                'association_purposes' => 'Jugar en compañía.',
                'association_board_pay' => BoardPay::Unpaid->value,
                'show_board' => false,
                'show_requests' => false,
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $settings = app(PortalSettingsInterface::class);
        $this->assertSame('1998-04-23', $settings->association()->foundedOn);
        $this->assertSame('Autonómico', $settings->association()->scope);
        $this->assertSame('Jugar en compañía.', $settings->association()->purposes);
        $this->assertSame(BoardPay::Unpaid, $settings->association()->boardPay);
        $this->assertFalse($settings->shows(PortalBlock::Board));
        $this->assertFalse($settings->shows(PortalBlock::Requests));
        $this->assertTrue($settings->shows(PortalBlock::Documents));
    }

    /**
     * Two people with the page open: hiding a block in one is not undone by correcting a text in
     * the other, opened before, or the site would take requests again without anybody deciding it.
     */
    public function test_a_page_opened_before_does_not_undo_what_another_saved(): void
    {
        $this->actingAsPanelAdmin();
        $first = Livewire::test(TransparencySettings::class);
        $second = Livewire::test(TransparencySettings::class);

        $first->fillForm(['show_requests' => false])->call('save')->assertHasNoFormErrors();
        $second->fillForm(['introduction' => 'Corregida'])->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified(__('transparency::messages.settings.saved'))
            // The page then shows what is stored
            ->assertSchemaStateSet(['show_requests' => false, 'introduction' => 'Corregida']);

        $settings = app(PortalSettingsInterface::class);
        $this->assertFalse($settings->shows(PortalBlock::Requests));
        $this->assertSame('Corregida', $settings->introduction()->text);
    }

    /**
     * Opened before an update of the module that brings a block: the page knows nothing of its
     * switch, which the form reads as off, and nobody has asked to hide it.
     */
    public function test_a_page_opened_before_a_block_existed_does_not_hide_it(): void
    {
        $this->actingAsPanelAdmin();
        $page = Livewire::test(TransparencySettings::class)->instance();
        $this->assertInstanceOf(TransparencySettings::class, $page);
        $key = PortalBlock::HeldAssemblies->settingKey();
        unset($page->loaded[$key], $page->data[$key]);
        $page->data['introduction'] = 'Corregida';

        $settings = app(PortalSettingsInterface::class);
        $page->save($settings);

        $this->assertSame('Corregida', $settings->introduction()->text);
        $this->assertTrue($settings->shows(PortalBlock::HeldAssemblies));
        // The page now knows it and can hide it
        $this->assertTrue($page->loaded[$key]);
    }

    public function test_taking_proposals_starts_off_and_is_turned_on_here(): void
    {
        $this->actingAsPanelAdmin();

        Livewire::test(TransparencySettings::class)
            ->assertSchemaStateSet([PortalSettingsDTO::TAKE_PROPOSALS => false])
            ->fillForm([PortalSettingsDTO::TAKE_PROPOSALS => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(app(PortalSettingsInterface::class)->takesAgendaProposals());
        Livewire::test(TransparencySettings::class)->assertSchemaStateSet([PortalSettingsDTO::TAKE_PROPOSALS => true]);
    }

    /**
     * Opened before the update that brings the switch, which somebody turns on meanwhile: the older
     * page reads it as off without anybody having touched it, and must leave it as it is.
     */
    public function test_a_page_opened_before_the_switch_existed_does_not_touch_it(): void
    {
        $this->actingAsPanelAdmin();
        $page = Livewire::test(TransparencySettings::class)->instance();
        $this->assertInstanceOf(TransparencySettings::class, $page);
        unset($page->loaded[PortalSettingsDTO::TAKE_PROPOSALS], $page->data[PortalSettingsDTO::TAKE_PROPOSALS]);
        $page->data['introduction'] = 'Corregida';
        $settings = app(PortalSettingsInterface::class);
        $settings->save(new PortalSettingsDTO(takesAgendaProposals: true));

        $page->save($settings);

        $this->assertSame('Corregida', $settings->introduction()->text);
        $this->assertTrue($settings->takesAgendaProposals());
        $this->assertTrue($page->loaded[PortalSettingsDTO::TAKE_PROPOSALS]);
    }

    public function test_a_value_changed_meanwhile_is_refused_with_a_warning_and_shown(): void
    {
        $this->actingAsPanelAdmin();
        $first = Livewire::test(TransparencySettings::class);
        $second = Livewire::test(TransparencySettings::class);

        $first->fillForm(['introduction' => 'La primera'])->call('save');
        $second->fillForm(['introduction' => 'La segunda', 'association_scope' => 'Nacional'])->call('save')
            ->assertNotified(__('transparency::messages.settings.changed_meanwhile', ['fields' => '«Texto de presentación»']))
            // The current value to decide on, and what else was being written, still to save
            ->assertSchemaStateSet(['introduction' => 'La primera', 'association_scope' => 'Nacional']);

        $settings = app(PortalSettingsInterface::class);
        $this->assertSame('La primera', $settings->introduction()->text);
        $this->assertSame('', $settings->association()->scope);

        $second->call('save')->assertNotified(__('transparency::messages.settings.saved'));
        $this->assertSame('La primera', $settings->introduction()->text);
        $this->assertSame('Nacional', $settings->association()->scope);
    }

    public function test_saving_without_changes_says_so_and_writes_nothing(): void
    {
        $this->actingAsPanelAdmin();

        Livewire::test(TransparencySettings::class)->call('save')
            ->assertNotified(__('transparency::messages.settings.nothing_to_save'));

        $this->assertNull(app(SettingsServiceInterface::class)->getStored('module_settings:transparency'));
    }

    /**
     * An empty form with every block on would be saved over what the site had.
     */
    public function test_settings_that_cannot_be_read_show_no_form_and_save_nothing(): void
    {
        $this->actingAsPanelAdmin();
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(introduction: 'Guardada', hidden: [PortalBlock::Requests]));
        $this->broken = true;
        DB::connection()->beforeExecuting(function (string $query, array $bindings): void {
            if ($this->broken && str_starts_with($query, 'select') && in_array('module_settings:transparency', $bindings, true)) {
                throw new RuntimeException('Connection lost');
            }
        });

        $page = Livewire::test(TransparencySettings::class)
            ->assertOk()
            ->assertSee(__('transparency::messages.settings.unreadable.heading'))
            ->assertFormFieldHidden('introduction')
            ->assertFormFieldHidden('show_requests')
            ->assertDontSee(__('common.save'));

        $this->broken = false;
        $page->call('save')->assertNotified(__('transparency::messages.settings.unreadable.heading'));

        $settings = app(PortalSettingsInterface::class);
        $this->assertSame('Guardada', $settings->introduction()->text);
        $this->assertFalse($settings->shows(PortalBlock::Requests));
    }

    public function test_the_foundation_day_is_not_after_today_and_the_texts_have_a_limit(): void
    {
        $this->actingAsPanelAdmin();

        Livewire::test(TransparencySettings::class)
            ->fillForm([
                'association_founded_on' => now()->addDays(2)->format('Y-m-d'),
                'association_scope' => str_repeat('a', AssociationDetails::SCOPE_MAX_LENGTH + 1),
                'association_purposes' => str_repeat('a', AssociationDetails::PURPOSES_MAX_LENGTH + 1),
            ])
            ->call('save')
            ->assertHasFormErrors(['association_founded_on', 'association_scope', 'association_purposes']);
    }

    /**
     * There is no switch for the rules, always shown, and the page says what hiding does not do.
     */
    public function test_there_is_a_switch_for_every_block_but_the_rules(): void
    {
        $this->actingAsPanelAdmin();
        $page = Livewire::test(TransparencySettings::class);

        foreach (PortalBlock::cases() as $block) {
            $page->assertFormFieldExists($block->settingKey());
        }

        $page->assertFormFieldDoesNotExist('show_rules')->assertSee('despublícalo');
    }

    public function test_the_facts_of_the_legal_texts_are_shown_read_only_with_what_is_missing(): void
    {
        $this->actingAsPanelAdmin();
        $core = app(SettingsServiceInterface::class);
        $core->set('legal_entity_name', 'Asociación <b>Lúdica</b> de Ejemplo');
        $core->set('legal_entity_cif', 'G00000000');

        Livewire::test(TransparencySettings::class)
            ->assertSee('Asociación <b>Lúdica</b> de Ejemplo')
            ->assertSee('G00000000')
            ->assertSee(__('transparency::messages.settings.legal.example'))
            ->assertSee(__('transparency::messages.settings.legal.empty'))
            ->assertFormFieldDoesNotExist('legal_entity_name');
    }

    public function test_the_link_to_the_legal_texts_is_only_for_who_can_open_them(): void
    {
        $this->registerOnAdminPanel([], [TransparencySettings::class]);
        $url = LegalPagesSettings::getUrl();

        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        Livewire::test(TransparencySettings::class)
            ->assertSee(__('transparency::messages.settings.legal.where'))
            ->assertDontSeeHtml('href="'.$url.'"');

        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE, 'pages.manage']));
        Livewire::test(TransparencySettings::class)->assertSeeHtml('href="'.$url.'"');
    }

    /**
     * An administrator only looking as somebody who manages the portal sees the page and saves
     * nothing: the panel refuses the save (RefuseChangesWhileOnlyLooking).
     */
    public function test_saving_is_refused_while_impersonating_in_read_only_mode(): void
    {
        $manager = $this->panelAccountWith([TransparencyPermissions::MANAGE]);
        $manager->forceFill(['display_name' => 'Marta'])->save();
        $this->actingAs($manager);
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $manager, ImpersonationMode::ReadOnly, 'log-id');

        Livewire::test(TransparencySettings::class)
            ->fillForm(['introduction' => 'Solo miraba'])
            ->call('save')
            ->assertNotified(__('filament.impersonation_read_only.refused', ['name' => 'Marta']));

        $this->assertSame('', app(PortalSettingsInterface::class)->introduction()->text);
        $this->assertNull(app(SettingsServiceInterface::class)->get('module_settings:transparency'));
    }

    /**
     * @param  array<string>  $permissionKeys
     */
    private function panelAccountWith(array $permissionKeys): UserModel
    {
        $role = RoleModel::create(['name' => 'tester_'.uniqid(), 'display_name' => 'Permissions tester']);

        foreach ($permissionKeys as $key) {
            $permission = PermissionModel::firstOrCreate(
                ['key' => $key],
                ['label' => $key, 'resource' => 'transparency', 'action' => 'manage'],
            );
            $role->permissions()->attach($permission->id);
        }

        $account = UserModel::factory()->editor()->create();
        app(AuthorizationServiceInterface::class)->assignRole($account, $role->name);

        return $account;
    }
}
