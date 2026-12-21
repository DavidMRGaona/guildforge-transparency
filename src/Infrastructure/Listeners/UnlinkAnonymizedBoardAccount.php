<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Listeners;

use App\Domain\Events\UserAnonymized;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;

/**
 * An anonymized account leaves the board's record: the link goes, the written name and the
 * position stay (they belong to the association, not to the profile). Permanent deletion needs no
 * listener: the foreign key sets the link to null.
 */
final class UnlinkAnonymizedBoardAccount
{
    public function handle(UserAnonymized $event): void
    {
        BoardMemberModel::query()->where('user_id', $event->userId)->update(['user_id' => null]);
    }
}
