<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Domain\Navigation\Enums\MenuVisibility;
use App\Filament\Clusters\SettingsCluster;
use App\Filament\Pages\Settings\LegalPagesSettings;
use App\Filament\Resources\MenuItemResource;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Navigation\Persistence\Eloquent\Models\MenuItemModel;
use App\Infrastructure\Persistence\Eloquent\Models\PermissionModel;
use App\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Action;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Database\Seeders\TransparencyMenuLinkSeeder;
use Modules\Transparency\Domain\Enums\BoardPay;
use Modules\Transparency\Domain\Enums\PortalAudience;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\ValueObjects\AssociationDetails;
use Modules\Transparency\Domain\ValueObjects\Introduction;
use Modules\Transparency\Filament\Pages\TransparencySettings;
use Modules\Transparency\TransparencyServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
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
            'show_grants' => 'hidden',
            'show_board' => 'members',
            'show_requests' => 'members',
            'show_statutes' => 'members',
            'let_search_engines_in' => false,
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
                'show_board' => 'hidden',
                'show_requests' => 'hidden',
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

        $first->fillForm(['show_requests' => 'hidden'])->call('save')->assertHasNoFormErrors();
        $second->fillForm(['introduction' => 'Corregida'])->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified(__('transparency::messages.settings.saved'))
            // The page then shows what is stored
            ->assertSchemaStateSet(['show_requests' => 'hidden', 'introduction' => 'Corregida']);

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
            ->assertNotified(__('transparency::messages.settings.changed_meanwhile', ['fields' => '"Texto de presentación"']))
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
        $this->breakTheSettings();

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
     * Each block offers only the audiences it admits, and the page says what hiding does not do.
     */
    public function test_every_block_offers_the_audiences_it_admits(): void
    {
        $this->actingAsPanelAdmin();
        $page = Livewire::test(TransparencySettings::class)->assertSee('despublícalo');

        foreach ([
            [['hidden', 'members', 'public'], [PortalBlock::Introduction, PortalBlock::Association, PortalBlock::Board, PortalBlock::MemberCount, PortalBlock::Fees, PortalBlock::Grants]],
            [['members', 'public'], [PortalBlock::Statutes, PortalBlock::InternalRules]],
            [['hidden', 'members'], [PortalBlock::Assembly, PortalBlock::HeldAssemblies, PortalBlock::Documents, PortalBlock::Requests]],
        ] as [$audiences, $blocks]) {
            foreach ($blocks as $block) {
                $page->assertFormFieldExists($block->settingKey(), static fn (ToggleButtons $field): bool => array_keys($field->getOptions()) === $audiences);
            }
        }
    }

    public function test_an_audience_a_block_does_not_offer_is_refused(): void
    {
        $this->actingAsPanelAdmin();

        Livewire::test(TransparencySettings::class)
            ->fillForm(['show_documents' => 'public', 'show_statutes' => 'hidden'])
            ->call('save')
            ->assertHasFormErrors(['show_documents', 'show_statutes']);

        $this->assertNull(app(SettingsServiceInterface::class)->getStored('module_settings:transparency'));
    }

    /**
     * The chosen option pressed again leaves none, which would show the members what was hidden
     */
    public function test_a_block_left_without_an_audience_is_refused(): void
    {
        $this->actingAsPanelAdmin();
        $settings = app(PortalSettingsInterface::class);
        $settings->save(new PortalSettingsDTO(hidden: [PortalBlock::Grants]));

        Livewire::test(TransparencySettings::class)
            ->fillForm(['show_grants' => null])
            ->call('save')
            ->assertHasFormErrors(['show_grants' => 'required']);

        $this->assertFalse($settings->shows(PortalBlock::Grants));
    }

    public function test_the_parts_made_public_and_the_search_engines_are_saved(): void
    {
        $this->actingAsPanelAdmin();

        Livewire::test(TransparencySettings::class)
            ->fillForm(['show_statutes' => 'public', 'show_fees' => 'public', 'let_search_engines_in' => true])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSchemaStateSet(['show_statutes' => 'public', 'show_fees' => 'public', 'let_search_engines_in' => true]);

        $settings = app(PortalSettingsInterface::class);
        $this->assertSame([PortalBlock::Statutes, PortalBlock::Fees], $settings->current()->public);
        $this->assertTrue($settings->letsSearchEnginesIn());
    }

    /**
     * Names of people go out to the internet: whoever does it says so, and only when it changes
     */
    public function test_making_the_board_public_needs_a_box_ticked(): void
    {
        $this->actingAsPanelAdmin();
        $settings = app(PortalSettingsInterface::class);
        $page = Livewire::test(TransparencySettings::class)->assertFormFieldHidden('board_names_go_public');

        $page->fillForm(['show_board' => 'public'])
            ->assertFormFieldVisible('board_names_go_public')
            ->call('save')
            ->assertHasFormErrors(['board_names_go_public' => 'accepted']);
        $this->assertSame(PortalAudience::Members, $settings->audienceOf(PortalBlock::Board));

        $page->fillForm(['board_names_go_public' => true])->call('save')->assertHasNoFormErrors();
        $this->assertSame(PortalAudience::Public, $settings->audienceOf(PortalBlock::Board));
        $this->assertStringNotContainsString('board_names_go_public', (string) app(SettingsServiceInterface::class)->getStored('module_settings:transparency'));

        // Public already: nothing to say again
        $page->assertFormFieldHidden('board_names_go_public')
            ->fillForm(['introduction' => 'Hola'])->call('save')->assertHasNoFormErrors();
        // Back, and public once more: it is asked again
        $page->fillForm(['show_board' => 'members'])->call('save')->assertHasNoFormErrors()
            ->fillForm(['show_board' => 'public'])->call('save')->assertHasFormErrors(['board_names_go_public']);
    }

    /**
     * The error by the field is easy to miss far down the page: somebody could think the rest was kept
     */
    public function test_a_save_that_misses_something_says_that_nothing_was_kept(): void
    {
        $this->actingAsPanelAdmin();
        $settings = app(PortalSettingsInterface::class);

        Livewire::test(TransparencySettings::class)
            ->fillForm(['show_board' => 'public', 'show_fees' => 'public', 'introduction' => 'Hola', PortalSettingsDTO::TAKE_PROPOSALS => true])
            ->call('save')
            ->assertHasFormErrors(['board_names_go_public' => 'accepted'])
            ->assertNotified(Notification::make()
                ->title('No se ha guardado nada')
                ->body('Revisa esto y vuelve a guardar: "Junta directiva".')
                ->danger()
                ->seconds(15));

        $this->assertSame([], $settings->current()->public);
        $this->assertTrue($settings->introduction()->isEmpty());
        $this->assertFalse($settings->takesAgendaProposals());
    }

    public function test_it_names_every_field_to_look_at_once(): void
    {
        $this->actingAsPanelAdmin();

        Livewire::test(TransparencySettings::class)
            ->fillForm([
                'show_board' => 'public',
                'show_grants' => null,
                'introduction' => str_repeat('a', Introduction::MAX_LENGTH + 1),
                AssociationDetails::SCOPE => str_repeat('a', AssociationDetails::SCOPE_MAX_LENGTH + 1),
            ])
            ->call('save')
            ->assertNotified(Notification::make()
                ->title('No se ha guardado nada')
                ->body('Revisa esto y vuelve a guardar: "Junta directiva", "Subvenciones y ayudas públicas", "Texto de presentación", "Ámbito territorial".')
                ->danger()
                ->seconds(15));
    }

    /**
     * Beside "Ajustes guardados", or any other answer, it would say the opposite of what happened
     */
    public function test_saving_again_takes_the_notice_away_whatever_comes_of_it(): void
    {
        $this->actingAsPanelAdmin();
        $settings = app(PortalSettingsInterface::class);
        $refused = static fn (): Testable => Livewire::test(TransparencySettings::class)
            ->fillForm(['show_board' => 'public', 'introduction' => 'Hola'])
            ->call('save')
            ->assertNotified('No se ha guardado nada');

        // Saved
        $page = $refused();
        $this->saveAgain($page->fillForm(['board_names_go_public' => true]), 'Ajustes guardados');
        // With nothing left to withdraw
        $page->call('save')->assertNotDispatched('close-notification');
        $settings->save(new PortalSettingsDTO);

        // Without changes
        $this->saveAgain($refused()->fillForm(['show_board' => 'members', 'introduction' => '']), 'No hay cambios que guardar');

        // Changed by somebody else
        $page = $refused();
        $settings->save(new PortalSettingsDTO(introduction: 'De otra persona'));
        $this->saveAgain($page->fillForm(['show_board' => 'members']), __('transparency::messages.settings.changed_meanwhile', ['fields' => '"Texto de presentación"']));
        $settings->save(new PortalSettingsDTO);

        // Settings that cannot be read
        $page = $refused();
        $this->breakTheSettings();
        $this->saveAgain($page->fillForm(['show_board' => 'members']), __('transparency::messages.settings.unreadable.heading'));
    }

    /**
     * Under the same id the browser keeps the notice there was, with what is left of its time
     */
    public function test_failing_again_replaces_the_notice_by_another_one(): void
    {
        $this->actingAsPanelAdmin();
        $page = Livewire::test(TransparencySettings::class)->fillForm(['show_board' => 'public'])->call('save');
        $first = $this->noticeOf($page);
        $this->assertNotNull($first);
        $this->assertSame([$first], $this->noticesShown());

        $page->call('save')->assertDispatched('close-notification', id: $first);

        $second = $this->noticeOf($page);
        $this->assertNotNull($second);
        $this->assertNotSame($first, $second);
        $this->assertSame([$second], $this->noticesShown());
    }

    /**
     * The site's menu link is for members until somebody changes it: the module never does, it says
     * so when something becomes public, and goes on saying so until the link is for everybody.
     */
    public function test_the_first_public_part_says_that_only_members_see_the_menu_link(): void
    {
        $this->actingAsPanelAdmin();
        app(TransparencyMenuLinkSeeder::class)->run();
        $heading = __('transparency::messages.settings.menu.heading');
        $page = Livewire::test(TransparencySettings::class)->assertDontSee($heading);

        $page->fillForm(['show_grants' => 'hidden'])->call('save')->assertNotNotified($heading)->assertDontSee($heading);
        $page->fillForm(['show_statutes' => 'public'])->call('save')
            ->assertNotified($heading)
            ->assertSee($heading)
            ->assertSee(MenuItemResource::getUrl());
        session()->forget('filament.notifications');
        // Only the first one, though the page still says it
        $page->fillForm(['show_fees' => 'public'])->call('save')->assertNotNotified($heading)->assertSee($heading);

        $this->assertSame(MenuVisibility::Members, MenuItemModel::query()->where('route', 'transparency.index')->firstOrFail()->visibility);
        MenuItemModel::query()->where('route', 'transparency.index')->update(['visibility' => 'public']);
        Livewire::test(TransparencySettings::class)->assertDontSee($heading);
    }

    public function test_the_way_to_the_menu_is_only_for_who_can_open_it(): void
    {
        app(TransparencyMenuLinkSeeder::class)->run();
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(public: [PortalBlock::Fees]));
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));

        Livewire::test(TransparencySettings::class)
            ->assertSee(__('transparency::messages.settings.menu.description_ask'))
            ->assertDontSee(MenuItemResource::getUrl());
    }

    /**
     * What is sent travels through the session, where an action keeps its address and not who may
     * press it: the notification of whoever cannot open the menu carries none.
     */
    public function test_the_notification_leads_to_the_menu_only_for_who_can_open_it(): void
    {
        app(TransparencyMenuLinkSeeder::class)->run();
        $settings = app(PortalSettingsInterface::class);

        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        Livewire::test(TransparencySettings::class)->fillForm(['show_fees' => 'public'])->call('save')->assertHasNoFormErrors();
        $asked = $this->sentAboutTheMenu();
        $this->assertSame([], $asked['urls']);
        $this->assertSame(__('transparency::messages.settings.menu.description_ask'), $asked['body']);

        $settings->save(new PortalSettingsDTO);
        $this->actingAsPanelAdmin();
        Livewire::test(TransparencySettings::class)->fillForm(['show_fees' => 'public'])->call('save')->assertHasNoFormErrors();
        $offered = $this->sentAboutTheMenu();
        $this->assertSame([MenuItemResource::getUrl()], $offered['urls']);
        $this->assertSame(__('transparency::messages.settings.menu.description'), $offered['body']);
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>, bool}> the links to the portal, and whether a visitor is left without one
     */
    public static function menuLinks(): iterable
    {
        $link = static fn (string $visibility, array $more = []): array => ['visibility' => $visibility, 'route' => 'transparency.index', ...$more];

        yield 'for members' => [[$link('members')], true];
        yield 'for whoever signed in' => [[$link('authenticated')], true];
        yield 'for a permission' => [[$link('permission', ['permissions' => ['events.view_any']])], true];
        yield 'for everybody' => [[$link('public')], false];
        yield 'one for members and another for everybody' => [[$link('members'), $link('public', ['location' => 'footer'])], false];
        yield 'the one for everybody turned off' => [[$link('members'), $link('public', ['is_active' => false])], true];
        yield 'for everybody by its address' => [[$link('members'), $link('public', ['route' => null, 'url' => '/transparencia'])], false];
        yield 'no link at all' => [[], false];
    }

    /**
     * @param  list<array<string, mixed>>  $links
     */
    #[DataProvider('menuLinks')]
    public function test_the_page_says_when_no_link_of_the_menu_is_seen_by_a_visitor(array $links, bool $says): void
    {
        $this->actingAsPanelAdmin();
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(public: [PortalBlock::Fees]));

        MenuItemModel::query()->delete();
        foreach ($links as $link) {
            $this->menuLink($link);
        }

        $page = Livewire::test(TransparencySettings::class);
        $heading = __('transparency::messages.settings.menu.heading');
        $says ? $page->assertSee($heading) : $page->assertDontSee($heading);
    }

    /** A link inside another is seen only with it */
    public function test_a_link_for_everybody_under_one_for_members_is_not_seen_by_a_visitor(): void
    {
        $this->actingAsPanelAdmin();
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(public: [PortalBlock::Fees]));
        MenuItemModel::query()->delete();
        $parent = $this->menuLink(['visibility' => 'members', 'url' => '/otra']);
        $this->menuLink(['visibility' => 'public', 'route' => 'transparency.index', 'parent_id' => $parent->id]);

        Livewire::test(TransparencySettings::class)->assertSee(__('transparency::messages.settings.menu.heading'));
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

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function menuLink(array $attributes): MenuItemModel
    {
        return MenuItemModel::query()->create([
            'id' => (string) Str::uuid7(), 'location' => 'header', 'label' => 'Enlace', 'target' => '_self',
            'permissions' => [], 'sort_order' => 1, 'is_active' => true, ...$attributes,
        ]);
    }

    /**
     * @return array{body: mixed, urls: list<?string>} the notification as it reaches the browser
     */
    private function sentAboutTheMenu(): array
    {
        app(NotificationMailbox::class)->flush();
        $page = new Notifications;
        $page->mount();
        $page->pullNotifications();
        $sent = $page->notifications->first(fn (Notification $notification): bool => $notification->getTitle() === __('transparency::messages.settings.menu.heading'));
        $this->assertInstanceOf(Notification::class, $sent);

        $urls = [];

        foreach ($sent->getActions() as $action) {
            $this->assertInstanceOf(Action::class, $action);
            $urls[] = $action->getUrl();
        }

        return ['body' => $sent->getBody(), 'urls' => $urls];
    }

    private function breakTheSettings(): void
    {
        $this->broken = true;
        DB::connection()->beforeExecuting(function (string $query, array $bindings): void {
            if ($this->broken && str_starts_with($query, 'select') && in_array('module_settings:transparency', $bindings, true)) {
                throw new RuntimeException('Connection lost');
            }
        });
    }

    /**
     * @param  Testable<TransparencySettings>  $page  after a save that kept nothing
     */
    private function saveAgain(Testable $page, string $says): void
    {
        $notice = $this->noticeOf($page);
        $this->assertNotNull($notice, $says);

        $page->call('save')->assertDispatched('close-notification', id: $notice);

        $titles = array_map(static fn (Notification $notification): mixed => $notification->getTitle(), $this->notifications());
        $this->assertContains($says, $titles);
        $this->assertNotContains('No se ha guardado nada', $titles);
        $this->assertNull($this->noticeOf($page));
    }

    /**
     * @param  Testable<TransparencySettings>  $page
     */
    private function noticeOf(Testable $page): ?string
    {
        return $page->instance()->notSavedNotice;
    }

    /**
     * @return list<string> ids of the notifications sent since they were last looked at
     */
    private function noticesShown(): array
    {
        return array_map(static fn (Notification $notification): string => $notification->getId(), $this->notifications());
    }

    /**
     * @return list<Notification>
     */
    private function notifications(): array
    {
        app(NotificationMailbox::class)->flush();
        $sent = new Notifications;
        $sent->mount();
        $sent->pullNotifications();

        return array_values(array_filter($sent->notifications->all(), static fn (mixed $notification): bool => $notification instanceof Notification));
    }
}
