<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Models;

use App\Application\Services\TimezoneServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Concerns\RecordsVisibleChanges;

/**
 * @property string $id
 * @property string $position
 * @property string|null $display_name null once the name was erased
 * @property string|null $user_id the linked account; null when none or once it was erased
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property int $sort
 * @property bool $name_erasure_pending its account was erased: the name goes once its period is over (BoardNames)
 * @property Carbon|null $visible_changed_at when what members read of it last changed
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class BoardMemberModel extends Model
{
    use HasUuids;
    use RecordsVisibleChanges;
    use StoresInstantsInStorageTimezone;

    protected $table = 'transparency_board_members';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['position', 'display_name', 'user_id', 'starts_on', 'ends_on', 'sort'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'sort' => 'integer',
            'name_erasure_pending' => 'boolean',
        ];
    }

    /**
     * The written name, or a neutral text in the reader's language once it was erased
     */
    public function shownName(): string
    {
        return $this->display_name ?? __('transparency::personal_data.board.erased_name');
    }

    /**
     * In force on a calendar day (`Y-m-d`): started by then and not ended before it. The day an
     * entry ends is still in force.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function inForceOn(Builder $query, string $day): Builder
    {
        return $query
            ->where('starts_on', '<=', $day)
            ->where(static function (Builder $ends) use ($day): void {
                $ends->whereNull('ends_on')->orWhere('ends_on', '>=', $day);
            });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function endedBefore(Builder $query, string $day): Builder
    {
        return $query->where('ends_on', '<', $day);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function startingAfter(Builder $query, string $day): Builder
    {
        return $query->where('starts_on', '>', $day);
    }

    protected function changesWhatMembersRead(): bool
    {
        $today = resolve(TimezoneServiceInterface::class)->today()->format('Y-m-d');
        $shown = $this->isInForce($this->starts_on, $this->ends_on, $today);

        // Coming back once its end is corrected, or leaving by one written late. An end still to
        // come, the account linked and anything of a past position are the panel's
        if ($shown !== ($this->exists && $this->isInForce($this->getOriginal('starts_on'), $this->getOriginal('ends_on'), $today))) {
            return true;
        }

        return $shown && $this->isDirty(['position', 'display_name', 'starts_on']);
    }

    private function isInForce(?DateTimeInterface $startsOn, ?DateTimeInterface $endsOn, string $day): bool
    {
        return $startsOn instanceof DateTimeInterface
            && $startsOn->format('Y-m-d') <= $day
            && (! $endsOn instanceof DateTimeInterface || $endsOn->format('Y-m-d') >= $day);
    }
}
