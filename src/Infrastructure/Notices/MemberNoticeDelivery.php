<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices;

use App\Application\Authorization\Services\AssociationMembersAmongInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Transparency\Domain\Enums\MemberNoticeKind;
use Modules\Transparency\Infrastructure\Notices\Jobs\DeliverMemberNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Models\NoticeDeliveryModel;
use Modules\Transparency\Notifications\AssemblyNotification;
use Modules\Transparency\Notifications\MemberNotification;
use Modules\Transparency\Notifications\PublicationsNotification;
use Throwable;

/**
 * Takes a notice to whoever is a member when it is sent, one batch of accounts per job. The core
 * says who is a member; when it cannot, the batch stays where it was and the job is tried again.
 */
final readonly class MemberNoticeDelivery
{
    public function __construct(
        private AssociationMembersAmongInterface $members,
        private int $batchSize = 100,
    ) {}

    /**
     * Starts a notice, inside the transaction that decides it: its first batch is queued with the
     * commit. Returns its id.
     *
     * @param  array<string, mixed>  $content  what the notification needs to be built again
     */
    public function start(MemberNoticeKind $kind, array $content): string
    {
        $delivery = NoticeDeliveryModel::query()->create(['id' => (string) Str::uuid7(), 'kind' => $kind, 'content' => $content]);
        DeliverMemberNoticeJob::dispatch($delivery->id)->afterCommit();

        return $delivery->id;
    }

    /**
     * Queues the notice for the next accounts and only then moves on, in one transaction with the
     * row locked: a cut in between repeats a batch at worst, and never skips one, and two runs of
     * the same job never take the same accounts.
     */
    public function deliverNextBatch(string $id): void
    {
        $more = DB::transaction(function () use ($id): bool {
            $delivery = NoticeDeliveryModel::query()->lockForUpdate()->find($id);

            if (! $delivery instanceof NoticeDeliveryModel) {
                return false;
            }

            // An assembly already started, everything taken down: nobody else gets it
            if (! $this->notificationOf($delivery)->stillStands()) {
                $delivery->delete();

                return false;
            }

            // Deactivated accounts and bots are out by the model's own scopes
            $accounts = UserModel::query()
                ->whereNull('anonymized_at')
                ->when($delivery->delivered_through !== null, static fn (Builder $query) => $query->where('id', '>', $delivery->delivered_through))
                ->orderBy('id')
                ->limit($this->batchSize)
                ->get();
            $ids = array_values($accounts->map(static fn (UserModel $account): string => (string) $account->id)->all());
            $members = $ids === [] ? [] : $this->members->among($ids);

            $this->queueFor(
                array_values($accounts->filter(static fn (UserModel $account): bool => isset($members[strtolower((string) $account->id)]))->all()),
                // Another one: what the check read (titles, places) never goes to the queue
                $this->notificationOf($delivery),
                $id,
            );

            if (count($ids) < $this->batchSize) {
                $delivery->delete();

                return false;
            }

            return $delivery->update(['delivered_through' => array_last($ids)]);
        });

        if ($more) {
            DeliverMemberNoticeJob::dispatch($id);
        }
    }

    /**
     * One account that cannot be reached does not leave the others without it; when none can, it is
     * the queue that fails, and the batch is tried again.
     *
     * @param  list<UserModel>  $accounts
     */
    private function queueFor(array $accounts, MemberNotification $notification, string $id): void
    {
        $failed = 0;
        $failure = null;

        foreach ($accounts as $account) {
            try {
                // A savepoint each: in PostgreSQL a failed query would spoil the rest of the batch
                DB::transaction(static fn () => $account->notify($notification));
            } catch (Throwable $exception) {
                $failed++;
                $failure = $exception;
                Log::warning('Transparency notice not delivered to an account', [
                    'notice_id' => $id,
                    'user_id' => $account->id,
                    'exception' => $exception::class,
                ]);
            }
        }

        if ($failure instanceof Throwable && $failed === count($accounts)) {
            throw $failure;
        }
    }

    private function notificationOf(NoticeDeliveryModel $delivery): MemberNotification
    {
        $notification = match ($delivery->kind) {
            MemberNoticeKind::Publications => PublicationsNotification::fromContent($delivery->id, $delivery->content),
            MemberNoticeKind::Assembly => AssemblyNotification::fromContent($delivery->content),
        };

        // Queued with the batch, never after its commit: a cut then would lose it
        return $notification->beforeCommit();
    }
}
