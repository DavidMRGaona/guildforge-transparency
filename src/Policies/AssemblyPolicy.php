<?php

declare(strict_types=1);

namespace Modules\Transparency\Policies;

use App\Infrastructure\Authorization\Policies\AuthorizesWithPermissions;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;

/**
 * Assemblies are managed with `transparency.manage` and nothing else; deleted one at a time.
 */
final class AssemblyPolicy
{
    use AuthorizesWithPermissions;

    public function viewAny(UserModel $user): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function view(UserModel $user, AssemblyModel $assembly): bool
    {
        return $this->viewAny($user);
    }

    public function create(UserModel $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(UserModel $user, AssemblyModel $assembly): bool
    {
        return $this->viewAny($user);
    }

    public function delete(UserModel $user, AssemblyModel $assembly): bool
    {
        return $this->viewAny($user);
    }

    public function deleteAny(UserModel $user): bool
    {
        return false;
    }

    public function forceDelete(UserModel $user, AssemblyModel $assembly): bool
    {
        return false;
    }

    public function restore(UserModel $user, AssemblyModel $assembly): bool
    {
        return false;
    }
}
