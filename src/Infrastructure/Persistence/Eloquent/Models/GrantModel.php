<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Concerns\RecordsVisibleChanges;

/**
 * @property string $id
 * @property string $grantor
 * @property string $purpose
 * @property int $year
 * @property int $awarded_cents
 * @property int|null $received_cents
 * @property string|null $resolution_document_id
 * @property Carbon|null $visible_changed_at when what members read of it last changed
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class GrantModel extends Model
{
    use HasUuids;
    use RecordsVisibleChanges;
    use StoresInstantsInStorageTimezone;

    protected $table = 'transparency_grants';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['grantor', 'purpose', 'year', 'awarded_cents', 'received_cents', 'resolution_document_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'awarded_cents' => 'integer',
            'received_cents' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<TransparencyDocumentModel, $this>
     */
    public function resolution(): BelongsTo
    {
        return $this->belongsTo(TransparencyDocumentModel::class, 'resolution_document_id');
    }

    protected function changesWhatMembersRead(): bool
    {
        return $this->isDirty(['grantor', 'purpose', 'year', 'awarded_cents', 'received_cents'])
            || TransparencyDocumentModel::linkChangesWhatMembersRead($this, 'resolution_document_id');
    }
}
