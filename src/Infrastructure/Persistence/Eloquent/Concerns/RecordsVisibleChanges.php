<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Concerns;

use Illuminate\Support\Carbon;

/**
 * Keeps in `visible_changed_at` when what members read of a record last changed, the date behind
 * «Actualizado el …». `updated_at` does not tell: it also moves with what only the panel shows (the
 * day a position will end, a resolution still in draft). A write that skips the model's events
 * (a conditional update) sets the column itself.
 *
 * @property Carbon|null $visible_changed_at
 */
trait RecordsVisibleChanges
{
    /**
     * Whether the pending save changes something members read (were the record published). True of
     * a new record as soon as it writes any of it.
     */
    abstract protected function changesWhatMembersRead(): bool;

    protected static function bootRecordsVisibleChanges(): void
    {
        static::saving(static function (self $record): void {
            if ($record->changesWhatMembersRead()) {
                $record->visible_changed_at = Carbon::now();
            }
        });
    }

    protected function initializeRecordsVisibleChanges(): void
    {
        $this->mergeCasts(['visible_changed_at' => 'datetime']);
    }
}
