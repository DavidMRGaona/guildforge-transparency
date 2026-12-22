<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Models;

use App\Domain\PrivateFiles\PrivateFileKind;
use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\MinutesApproval;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Concerns\RecordsVisibleChanges;

/**
 * A document of the archive. Written only through DocumentServiceInterface, which keeps the file in
 * the core's private store and lets go of it when the record no longer names it. Minutes carry their
 * approval (`approved_on`), written only by the service's approve and withdraw.
 *
 * @property string $id
 * @property string $title
 * @property DocumentType $type
 * @property Carbon $document_date
 * @property int|null $fiscal_year
 * @property string|null $description
 * @property DocumentStatus $status
 * @property string $file_path
 * @property PrivateFileKind $file_kind
 * @property int $file_bytes
 * @property Carbon|null $approved_on minutes only: the day they were approved; null while pending
 * @property string|null $assembly_id minutes only: the assembly they record
 * @property string|null $approving_assembly_id minutes only: the assembly that approved them
 * @property Carbon|null $visible_changed_at when what members read of it last changed
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class TransparencyDocumentModel extends Model
{
    use HasUuids;
    use RecordsVisibleChanges;
    use StoresInstantsInStorageTimezone;

    protected $table = 'transparency_documents';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'type',
        'document_date',
        'fiscal_year',
        'description',
        'status',
        'file_path',
        'file_kind',
        'file_bytes',
        'assembly_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
            'document_date' => 'date:Y-m-d',
            'fiscal_year' => 'integer',
            'status' => DocumentStatus::class,
            'file_kind' => PrivateFileKind::class,
            'file_bytes' => 'integer',
            'approved_on' => 'date:Y-m-d',
        ];
    }

    /**
     * Where minutes stand; null for any other kind of document
     */
    public function approval(): ?MinutesApproval
    {
        if ($this->type !== DocumentType::Minutes) {
            return null;
        }

        return $this->approved_on === null ? MinutesApproval::Pending : MinutesApproval::Approved;
    }

    /**
     * @return BelongsTo<AssemblyModel, $this>
     */
    public function assembly(): BelongsTo
    {
        return $this->belongsTo(AssemblyModel::class, 'assembly_id');
    }

    /**
     * @return BelongsTo<AssemblyModel, $this>
     */
    public function approvingAssembly(): BelongsTo
    {
        return $this->belongsTo(AssemblyModel::class, 'approving_assembly_id');
    }

    protected function changesWhatMembersRead(): bool
    {
        // The assemblies minutes are linked to are the panel's
        return $this->isDirty(['title', 'type', 'document_date', 'fiscal_year', 'description', 'status', 'file_path', 'approved_on']);
    }

    /**
     * Whether the pending save of a record that links a document gives or takes a link members see:
     * a draft is never linked in the portal, so linking or unlinking one changes nothing there.
     */
    public static function linkChangesWhatMembersRead(Model $record, string $column): bool
    {
        if (! $record->isDirty($column)) {
            return false;
        }

        return self::query()
            ->whereKey(array_filter([$record->getAttribute($column), $record->getOriginal($column)]))
            ->where('status', DocumentStatus::Published->value)
            ->exists();
    }
}
