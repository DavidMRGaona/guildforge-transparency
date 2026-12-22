<?php

declare(strict_types=1);

namespace Modules\Transparency\Policies;

use App\Infrastructure\Authorization\Policies\AuthorizesWithPermissions;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;

/**
 * The board reads and answers proposals with `transparency.manage`. Nobody creates, edits or deletes
 * them from the panel: members send them in the portal and the board only closes them with an answer.
 */
final class AgendaProposalPolicy
{
    use AuthorizesWithPermissions;

    public function viewAny(UserModel $user): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function view(UserModel $user, AgendaProposalModel $proposal): bool
    {
        return $this->viewAny($user);
    }

    /** Closing a proposal: «Aceptar» and «Rechazar» */
    public function close(UserModel $user, AgendaProposalModel $proposal): bool
    {
        return $this->authorize($user, TransparencyPermissions::MANAGE);
    }

    public function create(UserModel $user): bool
    {
        return false;
    }

    public function update(UserModel $user, AgendaProposalModel $proposal): bool
    {
        return false;
    }

    public function delete(UserModel $user, AgendaProposalModel $proposal): bool
    {
        return false;
    }

    public function deleteAny(UserModel $user): bool
    {
        return false;
    }

    public function restore(UserModel $user, AgendaProposalModel $proposal): bool
    {
        return false;
    }

    public function forceDelete(UserModel $user, AgendaProposalModel $proposal): bool
    {
        return false;
    }
}
