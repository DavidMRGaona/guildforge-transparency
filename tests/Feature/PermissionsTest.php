<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Authorization\Services\PermissionRegistryInterface;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Tests\Support\Modules\ModuleTestCase;

final class PermissionsTest extends ModuleTestCase
{
    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    public function test_enabling_the_module_registers_its_permission(): void
    {
        // The key the settings page checks, written out as the core stores it
        $this->assertTrue($this->app->make(PermissionRegistryInterface::class)->has('transparency:transparency.manage'));
    }

    public function test_the_label_is_translated_and_grouped_under_the_module(): void
    {
        $labels = [];

        foreach ($this->app->make(PermissionRegistryInterface::class)->forModule('transparency') as $permission) {
            $labels[$permission->key] = $permission->label;
            $this->assertSame('Transparencia', $permission->group);
            $this->assertNotSame('', (string) $permission->description, $permission->key);
        }

        $this->assertSame([TransparencyPermissions::MANAGE => 'Gestionar el portal de transparencia'], $labels);
    }

    /**
     * The portal belongs to the board: an administrator ticks the permission for the roles the
     * association creates. Reading the portal is not a permission at all: it is being a member.
     */
    public function test_the_permission_is_suggested_for_no_role_and_is_not_admin_only(): void
    {
        foreach ($this->app->make(PermissionRegistryInterface::class)->forModule('transparency') as $permission) {
            $this->assertSame([], $permission->defaultRoles, $permission->key);
            $this->assertFalse($permission->adminOnly, $permission->key);
        }
    }
}
