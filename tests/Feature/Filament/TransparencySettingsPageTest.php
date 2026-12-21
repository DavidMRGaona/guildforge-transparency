<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Filament\Clusters\SettingsCluster;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\PermissionModel;
use App\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\ValueObjects\Introduction;
use Modules\Transparency\Filament\Pages\TransparencySettings;
use Modules\Transparency\TransparencyServiceProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Sistema → Configuración → Transparencia»: the portal's settings, behind the module's own
 * permission (core#666). In this release only the introduction, written as plain text.
 */
final class TransparencySettingsPageTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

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
        app(PortalSettingsInterface::class)->saveIntroduction('Antes');

        Livewire::test(TransparencySettings::class)
            ->fillForm(['introduction' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('', app(PortalSettingsInterface::class)->introduction()->text);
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
