<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices;

use App\Application\Authorization\Services\AssociationMembersAmongInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Transparency\Infrastructure\Notices\Jobs\DeliverMemberNoticeJob;
use Modules\Transparency\Infrastructure\Notices\Models\NoticeDeliveryModel;
use Modules\Transparency\Notifications\MemberNotification;
use Throwable;

/**
 * Takes a notice to whoever is a member when it is sent, one batch of accounts per job. The core
 * says who is a member; when it cannot, the batch stays where it was and the job is tried again.
 */
final readonly class MemberNoticeDelivery
{
    /** Days a notice that never finished stays before its row is dropped */
    private const int ABANDONED_AFTER_DAYS = 30;

    public function __construct(
        private AssociationMembersAmongInterface $members,
        private int $batchSize = 100,
    ) {}

    /**
     * Starts a notice, inside the transaction that decides it: its first batch is queued with the
     * commit. Returns its id.
     *
     * @param  Closure(string): MemberNotification  $notification
     */
    public function start(Closure $notification): string
    {
        $id = (string) Str::uuid7();
        NoticeDeliveryModel::query()->where('created_at', '<', now()->subDays(self::ABANDONED_AFTER_DAYS))->delete();
        NoticeDeliveryModel::query()->create(['id' => $id]);
        DeliverMemberNoticeJob::dispatch($id, $notification($id))->afterCommit();

        return $id;
    }

    public function deliverNextBatch(string $id, MemberNotification $notification): void
    {
        $batch = DB::transaction(fn (): ?array => $this->takeBatch($id));

        if ($batch === null) {
            return;
        }

        [$accounts, $isLast] = $batch;

        // The next batch first: whatever happens to this one, the rest still get the notice
        if (! $isLast) {
            DeliverMemberNoticeJob::dispatch($id, $notification);
        }

        foreach ($accounts as $account) {
            try {
                $account->notify($notification);
            } catch (Throwable $exception) {
                // One account that cannot be reached does not leave the others without it
                Log::warning('Transparency notice not delivered to an account', [
                    'notice_id' => $id,
                    'user_id' => $account->id,
                    'exception' => $exception::class,
                ]);
            }
        }
    }

    /**
     * The members among the next accounts, which count as reached from now on: the row is locked,
     * so two runs of the same job never take the same accounts.
     *
     * @return array{0: list<UserModel>, 1: bool}|null the members and whether they are the last ones; null when it is out
     */
    private function takeBatch(string $id): ?array
    {
        $delivery = NoticeDeliveryModel::query()->lockForUpdate()->find($id);

        if (! $delivery instanceof NoticeDeliveryModel) {
            return null;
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
        $isLast = count($ids) < $this->batchSize;

        $isLast ? $delivery->delete() : $delivery->update(['delivered_through' => array_last($ids)]);

        return [
            array_values($accounts->filter(static fn (UserModel $account): bool => isset($members[strtolower((string) $account->id)]))->all()),
            $isLast,
        ];
    }
}
