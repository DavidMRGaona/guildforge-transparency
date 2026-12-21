<?php

declare(strict_types=1);

namespace Modules\Transparency;

use App\Application\Modules\DTOs\ModuleRouteDTO;
use App\Application\Modules\DTOs\PagePrefixDTO;
use App\Application\Modules\DTOs\PermissionDTO;
use App\Modules\ModuleServiceProvider;
use Filament\Pages\Page;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Filament\Pages\TransparencySettings;
use Modules\Transparency\Infrastructure\Services\ModulePortalSettings;

/**
 * Transparency («Transparencia»): the portal where the association's members read what the law
 * entitles them to know (LO 1/2002, art. 21.b and 14.2). `/transparencia` is for current members
 * only, asked on every request; the board manages it from the panel with `transparency.manage`.
 */
final class TransparencyServiceProvider extends ModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'transparency';
    }

    public function register(): void
    {
        parent::register();

        $this->app->bind(PortalSettingsInterface::class, ModulePortalSettings::class);
    }

    /**
     * Stored as "transparency:transparency.manage", suggested for no role: an administrator gives
     * it to the roles of the board in the role editor. Reading the portal is not a permission.
     *
     * @return array<PermissionDTO>
     */
    public function registerPermissions(): array
    {
        return [
            new PermissionDTO(
                name: 'transparency.manage',
                label: __('transparency::messages.permissions.manage'),
                group: __('transparency::messages.title'),
                description: __('transparency::messages.permissions.manage_description'),
                module: $this->moduleName(),
            ),
        ];
    }

    /**
     * The portal, for the menu editor (Sitio web → Navegación). The link itself is added once, for
     * members only, when the module is first enabled (TransparencyMenuLinkSeeder).
     *
     * @return array<ModuleRouteDTO>
     */
    public function registerRoutes(): array
    {
        return [
            new ModuleRouteDTO(
                routeName: 'transparency.index',
                label: __('transparency::messages.title'),
                module: $this->moduleName(),
            ),
        ];
    }

    /**
     * Module Vue pages live in resources/js/pages/Transparency/ and are rendered as
     * "Transparency/<Page>", inside the core's layout.
     *
     * @return array<PagePrefixDTO>
     */
    public function registerPagePrefixes(): array
    {
        return [
            new PagePrefixDTO(prefix: 'Transparency', module: $this->moduleName(), usesCoreLayout: true),
        ];
    }

    /**
     * @return class-string<Page>
     */
    public function getSettingsPage(): string
    {
        return TransparencySettings::class;
    }

    /**
     * @return array<class-string<Page>>
     */
    public function registerFilamentPages(): array
    {
        return [TransparencySettings::class];
    }
}
