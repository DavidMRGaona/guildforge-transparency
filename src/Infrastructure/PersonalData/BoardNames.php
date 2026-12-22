<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\PersonalData;

use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Privacy\ValueObjects\RetentionPeriod;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;

/**
 * How long the written name of a position outlives the account it was linked to: while the position
 * is held, and the site's period for former members after its last day. Then the name goes, and the
 * position and its dates stay.
 *
 * Every write here skips the model's events: none is a change members come to read about, so none
 * moves the board's «Actualizado el …».
 */
final readonly class BoardNames
{
    /** When the daily sweep erases the names whose period is over, in the display zone */
    public const string SWEEP_AT = '03:00';

    public function __construct(
        private RetentionPolicyInterface $retention,
        private TimezoneServiceInterface $timezone,
    ) {}

    /**
     * Drops the account's links and marks the names left as waiting to be erased. It does not need
     * the period, so it never fails because of it.
     */
    public function release(string $userId): void
    {
        BoardMemberModel::query()->where('user_id', $userId)->whereNotNull('display_name')->update(['name_erasure_pending' => true]);
        BoardMemberModel::query()->where('user_id', $userId)->update(['user_id' => null]);
    }

    /**
     * Erases every name whose period is over. A position with no end date never expires, and one
     * linked again to an account follows that account.
     */
    public function eraseExpired(): void
    {
        $period = $this->retention->formerMembers();

        DB::transaction(function () use ($period): void {
            $this->eraseExpiredOf(
                BoardMemberModel::query()
                    ->where('name_erasure_pending', true)
                    ->whereNull('user_id')
                    ->where('ends_on', '<', $this->timezone->today()->format('Y-m-d'))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(),
                $period,
            );
        });
    }

    /**
     * @param  Collection<int, BoardMemberModel>  $entries  locked by the caller
     */
    public function eraseExpiredOf(Collection $entries, RetentionPeriod $period): void
    {
        $today = $this->timezone->today();
        $expired = $entries->filter(fn (BoardMemberModel $entry): bool => $entry->ends_on !== null && $this->keptUntil($entry->ends_on, $period) <= $today);

        BoardMemberModel::query()->whereKey($expired->modelKeys())->update(['display_name' => null, 'name_erasure_pending' => false]);
    }

    /**
     * The day the name goes, at midnight in the display zone. For a position with no end date, the
     * earliest it could be: as if it ended today.
     */
    public function keptUntil(?DateTimeInterface $endsOn, RetentionPeriod $period): DateTimeImmutable
    {
        return $period->after($endsOn instanceof DateTimeInterface
            ? new DateTimeImmutable($endsOn->format('Y-m-d'), $this->timezone->displayTimezone())
            : $this->timezone->today());
    }

    /**
     * With the period in force now
     */
    public function currentlyKeptUntil(DateTimeInterface $endsOn): DateTimeImmutable
    {
        return $this->keptUntil($endsOn, $this->retention->formerMembers());
    }

    /**
     * The day of the next daily sweep: today only before its time
     */
    public function nextSweepDay(): DateTimeImmutable
    {
        $today = $this->timezone->today();

        return $this->timezone->toDisplay(Date::now())->format('H:i') < self::SWEEP_AT ? $today : $today->modify('+1 day');
    }
}
