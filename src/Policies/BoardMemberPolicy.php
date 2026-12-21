<?php

declare(strict_types=1);

namespace Modules\Transparency\Policies;

use App\Infrastructure\Authorization\Policies\AuthorizesWithPermissions;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;

/**
 * The board is managed with `transparency.manage` and nothing else; deleted one at a time.
 */
final class BoardMemberPolicy
{
    use AuthorizesWithPermissions;

    public function viewAny(UserModel $user): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function view(UserModel $user, BoardMemberModel $entry): bool
    {
        return $this->viewAny($user);
    }

    public function create(UserModel $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(UserModel $user, BoardMemberModel $entry): bool
    {
        return $this->viewAny($user);
    }

    public function delete(UserModel $user, BoardMemberModel $entry): bool
    {
        return $this->viewAny($user);
    }

    public function deleteAny(UserModel $user): bool
    {
        return false;
    }

    public function forceDelete(UserModel $user, BoardMemberModel $entry): bool
    {
        return false;
    }

    public function restore(UserModel $user, BoardMemberModel $entry): bool
    {
        return false;
    }
}
