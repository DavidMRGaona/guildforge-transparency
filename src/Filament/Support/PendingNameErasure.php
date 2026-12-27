<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Support;

use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Privacy\Exceptions\RetentionPolicyUnavailableException;
use App\Domain\Privacy\ValueObjects\RetentionPeriod;
use Closure;
use DateTimeImmutable;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Modules\Transparency\Infrastructure\PersonalData\BoardNames;

/**
 * What the form of a board position says of a name kept after its account was erased, worked out
 * with what is being written, before it is saved.
 */
final class PendingNameErasure
{
    /** The box that says the written name is of another person, so it no longer has to go */
    public const string SOMEBODY_ELSES = 'name_is_somebody_elses';

    /** The box that accepts an end date with which the next sweep erases the name */
    public const string ERASE_NOW = 'erase_name_now';

    /** The stored name waits to be erased, whatever the form holds */
    public static function isStoredFor(?Model $record): bool
    {
        return $record instanceof BoardMemberModel && $record->name_erasure_pending && $record->display_name !== null;
    }

    /** It would still wait once this form is saved: not linked to an account, not somebody else's */
    public static function staysAfterSaving(?Model $record, Get $get): bool
    {
        return self::isStoredFor($record) && blank($get('user_id')) && ! (bool) $get(self::SOMEBODY_ELSES);
    }

    /**
     * What the list says under each name; one linked again to an account follows that account. For one
     * drawing of the table: the period is read once, and only if some name waits.
     *
     * @return Closure(BoardMemberModel): ?string
     */
    public static function columnNotes(): Closure
    {
        $periodOff = null;

        return static function (BoardMemberModel $record) use (&$periodOff): ?string {
            if (! self::isStoredFor($record) || $record->user_id !== null) {
                return null;
            }

            $periodOff ??= self::isPeriodOff();

            return __('transparency::personal_data.board.pending.'.($periodOff ? 'column_off' : 'column'));
        };
    }

    /** Switched off on purpose, so no name goes whatever its dates. False when it cannot be read */
    public static function isPeriodOff(): bool
    {
        try {
            return ! app(BoardNames::class)->period() instanceof RetentionPeriod;
        } catch (RetentionPolicyUnavailableException) {
            return false;
        }
    }

    public static function explanation(mixed $endsOn): string
    {
        $day = self::day($endsOn);

        if (self::isPeriodOff()) {
            return __('transparency::personal_data.board.pending.'.($day instanceof DateTimeImmutable ? 'off' : 'off_no_end'));
        }

        if (! $day instanceof DateTimeImmutable) {
            return __('transparency::personal_data.board.pending.no_end');
        }

        $until = self::keptUntil($day);

        return match (true) {
            ! $until instanceof DateTimeImmutable => __('transparency::personal_data.board.pending.unknown'),
            self::goesInNextSweep($until) => __('transparency::personal_data.board.pending.next_sweep'),
            default => __('transparency::personal_data.board.pending.on', ['date' => $until->format('d/m/Y')]),
        };
    }

    /**
     * With this end date the period is over by the next daily sweep. False when the period cannot
     * be read or is switched off: the sweep erases no name then.
     */
    public static function isDueNextSweep(mixed $endsOn): bool
    {
        $day = self::day($endsOn);
        $until = $day instanceof DateTimeImmutable ? self::keptUntil($day) : null;

        return $until instanceof DateTimeImmutable && self::goesInNextSweep($until);
    }

    /** The one rule of the help and of the box to accept, so both always tell the same */
    private static function goesInNextSweep(DateTimeImmutable $until): bool
    {
        return $until <= app(BoardNames::class)->nextSweepDay();
    }

    private static function keptUntil(DateTimeImmutable $endsOn): ?DateTimeImmutable
    {
        try {
            return app(BoardNames::class)->currentlyKeptUntil($endsOn);
        } catch (RetentionPolicyUnavailableException) {
            return null;
        }
    }

    /** The picker's state (`Y-m-d`, with or without a time); null for anything else */
    private static function day(mixed $state): ?DateTimeImmutable
    {
        if (! is_string($state)) {
            return null;
        }

        $day = DateTimeImmutable::createFromFormat('!Y-m-d', substr($state, 0, 10), app(TimezoneServiceInterface::class)->displayTimezone());

        return $day === false ? null : $day;
    }
}
