<?php

declare(strict_types=1);

namespace Modules\Transparency\Policies;

use App\Infrastructure\Authorization\Policies\AuthorizesWithPermissions;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;

/**
 * Versions of the statutes and the internal rules are managed with `transparency.manage`. Only
 * drafts and proposals are deleted, one at a time: what was in force is the association's history.
 */
final class RuleVersionPolicy
{
    use AuthorizesWithPermissions;

    public function viewAny(UserModel $user): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function view(UserModel $user, RuleVersionModel $version): bool
    {
        return $this->viewAny($user);
    }

    public function create(UserModel $user): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function update(UserModel $user, RuleVersionModel $version): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function delete(UserModel $user, RuleVersionModel $version): bool
    {
        return $version->status->isDeletable() && $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function deleteAny(UserModel $user): bool
    {
        return false;
    }

    public function forceDelete(UserModel $user, RuleVersionModel $version): bool
    {
        return false;
    }

    public function restore(UserModel $user, RuleVersionModel $version): bool
    {
        return false;
    }
}
