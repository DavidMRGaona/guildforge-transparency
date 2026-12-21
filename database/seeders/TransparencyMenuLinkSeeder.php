<?php

declare(strict_types=1);

namespace Modules\Transparency\Database\Seeders;

use App\Domain\Navigation\Entities\MenuItem;
use App\Domain\Navigation\Enums\LinkTarget;
use App\Domain\Navigation\Enums\MenuLocation;
use App\Domain\Navigation\Enums\MenuVisibility;
use App\Domain\Navigation\Repositories\MenuItemRepositoryInterface;
use App\Domain\Navigation\ValueObjects\MenuItemId;
use Illuminate\Database\Seeder;

/**
 * Adds «Transparencia» at the end of the header menu, for association members only (core#1016),
 * when the module is first enabled. It carries the module's name, so the core hides it while the
 * module is disabled and removes it on uninstall; admins move, deactivate or delete it in Sitio web
 * → Navegación. Never added twice, and never again once deleted (seeders run once). The link only
 * hides the way in: the page checks membership again on every request.
 */
final class TransparencyMenuLinkSeeder extends Seeder
{
    public const string ROUTE = 'transparency.index';

    public function run(): void
    {
        $menu = app(MenuItemRepositoryInterface::class);

        foreach ($menu->all() as $item) {
            if ($item->route() === self::ROUTE) {
                return;
            }
        }

        $menu->save(new MenuItem(
            id: MenuItemId::generate(),
            location: MenuLocation::Header,
            parentId: null,
            label: __('transparency::messages.title'),
            url: null,
            route: self::ROUTE,
            routeParams: [],
            icon: 'heroicon-o-scale',
            target: LinkTarget::Self,
            visibility: MenuVisibility::Members,
            permissions: [],
            sortOrder: $menu->maxSortOrder(MenuLocation::Header) + 10,
            isActive: true,
            module: 'transparency',
        ));
    }
}
