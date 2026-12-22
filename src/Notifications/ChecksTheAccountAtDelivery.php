<?php

declare(strict_types=1);

namespace Modules\Transparency\Notifications;

use App\Application\Authorization\Services\AssociationMembersAmongInterface;
use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;

/**
 * What a queued notice asks about its account when it is delivered, inside shouldSend(). When the
 * core cannot say who is a member the check throws, and the queue tries that delivery again: asked
 * later, while the notice is built, the bell would swallow the error and lose the notice.
 */
trait ChecksTheAccountAtDelivery
{
    /** Each delivery to an account is on its own once queued: it is tried for about two hours */
    public int $tries = 6;

    /** @var list<int> seconds */
    public array $backoff = [60, 300, 900, 1800, 3600];

    /**
     * An account in use, and nobody impersonating
     *
     * @phpstan-assert-if-true UserModel $notifiable
     */
    private function mayBeTold(object $notifiable): bool
    {
        return $notifiable instanceof UserModel
            && ! $notifiable->trashed()
            && $notifiable->anonymized_at === null
            && ! $notifiable->isBot()
            && ! app(ImpersonationContextInterface::class)->isActive();
    }

    private function isMember(UserModel $account): bool
    {
        $id = strtolower((string) $account->id);

        return isset(app(AssociationMembersAmongInterface::class)->among([$id])[$id]);
    }
}
