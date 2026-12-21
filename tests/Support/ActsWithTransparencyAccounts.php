<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\PermissionModel;
use App\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;

/**
 * Accounts for the module's tests: members of the association, and panel accounts holding only the
 * permissions a test names.
 */
trait ActsWithTransparencyAccounts
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function member(array $attributes = []): UserModel
    {
        $member = UserModel::factory()->create($attributes);
        app(AuthorizationServiceInterface::class)->assignRole($member, AssociationMembershipServiceInterface::DEFAULT_ROLE);

        return $member;
    }

    /**
     * @param  list<string>  $permissionKeys
     */
    protected function panelAccountWith(array $permissionKeys): UserModel
    {
        $role = RoleModel::create(['name' => 'tester_'.uniqid(), 'display_name' => 'Permissions tester']);

        foreach ($permissionKeys as $key) {
            $permission = PermissionModel::firstOrCreate(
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
