<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One article of a version of the rules, as RuleTextParser found it.
 *
 * @property string $id
 * @property string $version_id
 * @property int $position
 * @property list<string> $headings
 * @property string $label
 * @property string|null $number
 * @property string|null $title
 * @property string $body
 * @property string $anchor
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class RuleArticleModel extends Model
{
    use HasUuids;
    use StoresInstantsInStorageTimezone;

    protected $table = 'transparency_rule_articles';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['version_id', 'position', 'headings', 'label', 'number', 'title', 'body', 'anchor'];

    /**
     * @return BelongsTo<RuleVersionModel, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(RuleVersionModel::class, 'version_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'headings' => 'array',
        ];
    }
}
