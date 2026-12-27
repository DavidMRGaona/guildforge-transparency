<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Models;

use App\Application\Services\TimezoneServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Transparency\Domain\GrantRules;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Concerns\RecordsVisibleChanges;

/**
 * @property string $id
 * @property string $grantor
 * @property string $purpose
 * @property int $year
 * @property int $awarded_cents
 * @property int|null $received_cents
 * @property int|null $returned_cents
 * @property string|null $resolution_document_id
 * @property string|null $source_module the module whose grant it follows; none when it is written by hand
 * @property string|null $source_grant_id its id there
 * @property bool $received_by_hand whether what was received is said here though the rest follows the treasury
 * @property Carbon|null $source_read_at when its amounts were last read
 * @property Carbon|null $source_withdrawn_at since when that module says it is not awarded any more
 * @property Carbon|null $visible_changed_at when what members read of it last changed
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class GrantModel extends Model
{
    use HasUuids;
    use RecordsVisibleChanges;
    use StoresInstantsInStorageTimezone;

    /** What the treasury says of one that follows it */
    public const array AMOUNTS = ['awarded_cents', 'received_cents', 'returned_cents'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['received_by_hand' => false];

    protected $table = 'transparency_grants';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['grantor', 'purpose', 'year', 'awarded_cents', 'received_cents', 'returned_cents', 'received_by_hand', 'resolution_document_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'awarded_cents' => 'integer',
            'received_cents' => 'integer',
            'returned_cents' => 'integer',
            'received_by_hand' => 'boolean',
            'source_read_at' => 'datetime',
            'source_withdrawn_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<TransparencyDocumentModel, $this>
     */
    public function resolution(): BelongsTo
    {
        return $this->belongsTo(TransparencyDocumentModel::class, 'resolution_document_id');
    }

    /** Whether its amounts are the treasury's and not written here */
    public function followsTreasury(): bool
    {
        return $this->source_module !== null;
    }

    /**
     * The day its amounts are of, `Y-m-d` in the display zone, when they follow a treasury that has not
     * answered for a while; none while they are up to date or written here. Never the day of what was
     * received when that is written by hand.
     */
    public function amountsAsOf(): ?string
    {
        $read = $this->source_read_at;

        return $this->followsTreasury() && $read instanceof Carbon && $read->isBefore(Carbon::now()->subHours(GrantRules::AMOUNTS_STALE_AFTER_HOURS))
            ? app(TimezoneServiceInterface::class)->toDisplay($read)->format('Y-m-d')
            : null;
    }

    protected function changesWhatMembersRead(): bool
    {
        return $this->isDirty(['grantor', 'purpose', 'year', 'awarded_cents', 'received_cents'])
            // Nothing given back is not said, whether it is nothing or nobody wrote it
            || (int) $this->returned_cents !== (int) $this->getOriginal('returned_cents')
            // In the portal again, though it says the same
            || $this->isDirty('source_withdrawn_at')
            || TransparencyDocumentModel::linkChangesWhatMembersRead($this, 'resolution_document_id');
    }
}
