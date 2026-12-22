<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\ProposalStatus;

/**
 * An item a member proposes to the board for an agenda.
 *
 * @property string $id
 * @property string $user_id
 * @property string $point
 * @property string $reason
 * @property string|null $assembly_id the assembly it was sent for, while it exists
 * @property AssemblyKind|null $assembly_kind the kind, the instant and the status of that assembly, for when it no longer does
 * @property Carbon|null $assembly_held_at
 * @property AssemblyStatus|null $assembly_status
 * @property ProposalStatus $status
 * @property string|null $response
 * @property string|null $closed_by
 * @property Carbon|null $closed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read UserModel|null $proposer
 * @property-read UserModel|null $closer
 * @property-read AssemblyModel|null $assembly
 */
final class AgendaProposalModel extends Model
{
    use HasUuids;
    use StoresInstantsInStorageTimezone;

    protected $table = 'transparency_agenda_proposals';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id', 'point', 'reason', 'assembly_id', 'assembly_kind', 'assembly_held_at',
        'assembly_status', 'status', 'response', 'closed_by', 'closed_at',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'assembly_kind' => AssemblyKind::class,
            'assembly_held_at' => 'datetime',
            'assembly_status' => AssemblyStatus::class,
            'status' => ProposalStatus::class,
            'closed_at' => 'datetime',
        ];
    }

    /**
     * The assembly it was sent for as it stands now or, once deleted, as it was last: that one does
     * not exist in the table. Null when it was sent for none in particular.
     */
    public function intendedAssembly(): ?AssemblyModel
    {
        if ($this->assembly instanceof AssemblyModel) {
            return $this->assembly;
        }

        return $this->assembly_kind instanceof AssemblyKind && $this->assembly_held_at instanceof Carbon
            ? new AssemblyModel(['kind' => $this->assembly_kind, 'held_at' => $this->assembly_held_at])
            : null;
    }

    /**
     * It was sent for an assembly that is not going to be held: cancelled, or deleted. One deleted
     * after it was held is not said to be cancelled.
     */
    public function isAssemblyCalledOff(): bool
    {
        return $this->assembly instanceof AssemblyModel
            ? $this->assembly->status === AssemblyStatus::Cancelled
            : $this->assembly_kind instanceof AssemblyKind && $this->assembly_status !== AssemblyStatus::Held;
    }

    /**
     * @return BelongsTo<AssemblyModel, $this>
     */
    public function assembly(): BelongsTo
    {
        return $this->belongsTo(AssemblyModel::class, 'assembly_id');
    }

    /**
     * @return BelongsTo<UserModel, $this>
     */
    public function proposer(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'user_id')->withTrashed();
    }

    /**
     * @return BelongsTo<UserModel, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'closed_by')->withTrashed();
    }
}
