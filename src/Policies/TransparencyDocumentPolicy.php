<?php

declare(strict_types=1);

namespace Modules\Transparency\Policies;

use App\Infrastructure\Authorization\Policies\AuthorizesWithPermissions;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;

/**
 * The archive is managed with `transparency.manage`, drafts included. Members read published
 * documents on the site, which is not a permission (EnsureAssociationMember). One at a time: there
 * is no bulk deletion, and deleted documents are gone with their file.
 */
final class TransparencyDocumentPolicy
{
    use AuthorizesWithPermissions;

    public function viewAny(UserModel $user): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function view(UserModel $user, TransparencyDocumentModel $document): bool
    {
        return $this->viewAny($user);
    }

    public function create(UserModel $user): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function update(UserModel $user, TransparencyDocumentModel $document): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function delete(UserModel $user, TransparencyDocumentModel $document): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function deleteAny(UserModel $user): bool
    {
        return false;
    }

    public function forceDelete(UserModel $user, TransparencyDocumentModel $document): bool
    {
        return false;
    }

    public function forceDeleteAny(UserModel $user): bool
    {
        return false;
    }

    public function restore(UserModel $user, TransparencyDocumentModel $document): bool
    {
        return false;
    }

    public function restoreAny(UserModel $user): bool
    {
        return false;
    }

    public function reorder(UserModel $user): bool
    {
        return false;
    }
}
