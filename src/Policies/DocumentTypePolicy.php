<?php

declare(strict_types=1);

namespace Modules\Transparency\Policies;

use App\Infrastructure\Authorization\Policies\AuthorizesWithPermissions;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentTypeModel;

/**
 * Whoever manages the archive decides its types. The platform's are never deleted, and there is no
 * bulk deletion.
 */
final class DocumentTypePolicy
{
    use AuthorizesWithPermissions;

    public function viewAny(UserModel $user): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function view(UserModel $user, DocumentTypeModel $type): bool
    {
        return $this->viewAny($user);
    }

    public function create(UserModel $user): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function update(UserModel $user, DocumentTypeModel $type): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function delete(UserModel $user, DocumentTypeModel $type): bool
    {
        return DocumentType::tryFrom($type->key) === null && $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function deleteAny(UserModel $user): bool
    {
        return false;
    }

    public function forceDelete(UserModel $user, DocumentTypeModel $type): bool
    {
        return false;
    }

    public function forceDeleteAny(UserModel $user): bool
    {
        return false;
    }

    public function restore(UserModel $user, DocumentTypeModel $type): bool
    {
        return false;
    }

    public function restoreAny(UserModel $user): bool
    {
        return false;
    }

    public function reorder(UserModel $user): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }
}
