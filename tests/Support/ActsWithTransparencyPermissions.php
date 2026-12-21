<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\PermissionModel;
use App\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;

/**
 * Accounts that enter the panel and hold only the transparency permissions a test names.
 */
trait ActsWithTransparencyPermissions
{
    protected function userWith(string ...$permissionKeys): UserModel
    {
        $role = RoleModel::query()->create(['name' => 'tester_'.uniqid(), 'display_name' => 'Permissions tester']);

        foreach ($permissionKeys as $key) {
            $permission = PermissionModel::query()->firstOrCreate(
                ['key' => $key],
                ['label' => $key, 'resource' => 'transparency', 'action' => 'test', 'module' => 'transparency'],
            );
            $role->permissions()->attach($permission->id);
        }

        // The editor state gives `admin.access`, so the account enters the panel
        $user = UserModel::factory()->editor()->create();
        $user->roles()->attach($role->id);

        return $user;
    }

    /**
     * The same, through the core's role service, which also refreshes the authorization cache.
     *
     * @param  list<string>  $permissionKeys
     */
    protected function panelAccountWith(array $permissionKeys): UserModel
    {
        $role = RoleModel::query()->create(['name' => 'tester_'.uniqid(), 'display_name' => 'Permissions tester']);

        foreach ($permissionKeys as $key) {
            $permission = PermissionModel::query()->firstOrCreate(
                ['key' => $key],
                ['label' => $key, 'resource' => 'transparency', 'action' => 'manage'],
            );
            $role->permissions()->attach($permission->id);
        }

        // The editor state gives `admin.access`, so the account enters the panel
        $account = UserModel::factory()->editor()->create();
        app(AuthorizationServiceInterface::class)->assignRole($account, $role->name);

        return $account;
    }
}
