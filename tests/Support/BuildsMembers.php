<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\PermissionModel;
use App\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;

/**
 * Accounts for the tests: association members, and a board account holding `transparency.manage`.
 */
trait BuildsMembers
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    private function member(array $attributes = []): UserModel
    {
        $member = UserModel::factory()->create($attributes);
        app(AuthorizationServiceInterface::class)->assignRole($member, AssociationMembershipServiceInterface::DEFAULT_ROLE);

        return $member;
    }

    /**
     * A member of the association whose role also holds `transparency.manage`.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function manager(array $attributes = [], string $role = 'junta'): UserModel
    {
        $permission = PermissionModel::firstOrCreate(
            ['key' => TransparencyPermissions::MANAGE],
            ['label' => 'Gestionar', 'resource' => 'transparency', 'action' => 'manage'],
        );
        $board = RoleModel::firstOrCreate(['name' => $role], ['display_name' => 'Junta']);
        $board->permissions()->syncWithoutDetaching([$permission->id]);

        $account = $this->member($attributes);
        app(AuthorizationServiceInterface::class)->assignRole($account, $role);

        return $account;
    }
}
