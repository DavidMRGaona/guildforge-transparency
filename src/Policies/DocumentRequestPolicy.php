<?php

declare(strict_types=1);

namespace Modules\Transparency\Policies;

use App\Infrastructure\Authorization\Policies\AuthorizesWithPermissions;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;

/**
 * The board reads and answers requests with `transparency.manage`. Nobody creates, edits or deletes
 * them from the panel: members ask in the portal and the board only closes them with an answer.
 */
final class DocumentRequestPolicy
{
    use AuthorizesWithPermissions;

    public function viewAny(UserModel $user): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function view(UserModel $user, DocumentRequestModel $request): bool
    {
        return $this->viewAny($user);
    }

    /** Closing a request: «Atender» and «Rechazar» */
    public function close(UserModel $user, DocumentRequestModel $request): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function create(UserModel $user): bool
    {
        return false;
    }

    public function update(UserModel $user, DocumentRequestModel $request): bool
    {
        return false;
    }

    public function delete(UserModel $user, DocumentRequestModel $request): bool
    {
        return false;
    }

    public function deleteAny(UserModel $user): bool
    {
        return false;
    }

    public function restore(UserModel $user, DocumentRequestModel $request): bool
    {
        return false;
    }

    public function forceDelete(UserModel $user, DocumentRequestModel $request): bool
    {
        return false;
    }
}
