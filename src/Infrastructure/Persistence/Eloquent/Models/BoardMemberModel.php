<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Concerns\RecordsVisibleChanges;

/**
 * @property string $id
 * @property string $position
 * @property string $display_name
 * @property string|null $user_id the linked account; null when none or once it was erased
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 * @property int $sort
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
        ];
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
        // When it will end and which account it is linked to are the panel's
        return $this->isDirty(['position', 'display_name', 'starts_on']);
    }
}
