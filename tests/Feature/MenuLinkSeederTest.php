<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Domain\Navigation\Enums\MenuLocation;
use App\Domain\Navigation\Enums\MenuVisibility;
use App\Infrastructure\Navigation\Persistence\Eloquent\Models\MenuItemModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Transparency\Database\Seeders\TransparencyMenuLinkSeeder;
use Modules\Transparency\TransparencyServiceProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Transparencia» in the header, for association members only (core#1016), added once when the
 * module is first enabled; admins move, hide or delete it in Sitio web → Navegación.
 */
final class MenuLinkSeederTest extends ModuleTestCase
{
    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    public function test_the_link_is_added_once_for_members_as_the_modules_own(): void
    {
        (new TransparencyMenuLinkSeeder)->run();
        (new TransparencyMenuLinkSeeder)->run();

        $link = MenuItemModel::query()->where('route', TransparencyMenuLinkSeeder::ROUTE)->sole();
        $this->assertSame('transparency', $link->module);
        $this->assertSame('Transparencia', $link->label);
        $this->assertSame(MenuLocation::Header, $link->location);
        $this->assertSame(MenuVisibility::Members, $link->visibility);
        $this->assertTrue($link->is_active);
    }

    public function test_the_page_is_offered_to_the_menu_editor(): void
    {
        $routes = (new TransparencyServiceProvider(app()))->registerRoutes();

        $this->assertCount(1, $routes);
        $this->assertSame('transparency.index', $routes[0]->routeName);
        $this->assertSame('Transparencia', $routes[0]->label);
        $this->assertSame('transparency', $routes[0]->module);
        $this->assertSame('/transparencia', route('transparency.index', absolute: false));
    }

    public function test_the_route_is_known_under_its_name(): void
    {
        $this->actingAs(UserModel::factory()->create())->get(route('transparency.index'))->assertForbidden();
    }
}
