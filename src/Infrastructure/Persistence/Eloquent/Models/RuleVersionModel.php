<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Enums\RuleVersionStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Concerns\RecordsVisibleChanges;

/**
 * A version of the statutes or the internal rules. Written only through RuleVersionServiceInterface.
 *
 * @property string $id
 * @property RuleKind $kind
 * @property RuleVersionStatus $status
 * @property string $name
 * @property string $source_text
 * @property string|null $in_force_kind
 * @property string|null $proposed_kind
 * @property CarbonImmutable|null $assembly_on
 * @property CarbonImmutable|null $approved_on
 * @property CarbonImmutable|null $registered_on
 * @property CarbonImmutable|null $repealed_on
 * @property string|null $copy_path the PDF of the certified or registered copy in the core's private store
 * @property int|null $copy_bytes
 * @property Carbon|null $visible_changed_at when what members read of it last changed
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int|null $articles_count
 */
final class RuleVersionModel extends Model
{
    use HasUuids;
    use RecordsVisibleChanges;
    use StoresInstantsInStorageTimezone;

    protected $table = 'transparency_rule_versions';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'kind', 'status', 'name', 'source_text', 'in_force_kind', 'proposed_kind',
        'assembly_on', 'approved_on', 'registered_on', 'repealed_on',
    ];

    /**
     * @return HasMany<RuleArticleModel, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(RuleArticleModel::class, 'version_id')->orderBy('position');
    }

    /**
     * Versions members read on the portal: proposals, the one in force and repealed ones.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereIn('status', RuleVersionStatus::publishedValues());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => RuleKind::class,
            'status' => RuleVersionStatus::class,
            'assembly_on' => 'immutable_date',
            'approved_on' => 'immutable_date',
            'registered_on' => 'immutable_date',
            'repealed_on' => 'immutable_date',
            'copy_bytes' => 'integer',
        ];
    }

    protected function changesWhatMembersRead(): bool
    {
        return $this->isDirty(['status', 'name', 'source_text', 'assembly_on', 'approved_on', 'registered_on', 'repealed_on'])
            // The portal does not offer the copy of a proposal
            || ($this->isDirty('copy_path') && $this->status !== RuleVersionStatus::Proposed);
    }
}
