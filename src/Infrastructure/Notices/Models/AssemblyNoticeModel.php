<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyNoticeKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Notices\AssemblyPlan;

/**
 * An assembly as members last heard of it, and when the notice waiting about it is due. The
 * announced columns are null until they hear of it for the first time.
 *
 * @property string $assembly_id
 * @property AssemblyStatus|null $announced_status
 * @property AssemblyKind|null $announced_kind
 * @property Carbon|null $announced_held_at
 * @property Carbon|null $announced_second_call_at
 * @property string|null $announced_place
 * @property string|null $announced_online_url
 * @property bool $cancellation_told members got the notice of its cancellation
 * @property string|null $wait_id the wait of the notice about to go; null while none is
 * @property Carbon|null $due_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class AssemblyNoticeModel extends Model
{
    use StoresInstantsInStorageTimezone;

    protected $table = 'transparency_assembly_notices';

    protected $primaryKey = 'assembly_id';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'assembly_id', 'announced_status', 'announced_kind', 'announced_held_at', 'announced_second_call_at', 'announced_place',
        'announced_online_url', 'cancellation_told', 'wait_id', 'due_at',
    ];

    public function announced(): ?AssemblyPlan
    {
        if ($this->announced_status === null || $this->announced_kind === null || $this->announced_held_at === null) {
            return null;
        }

        return new AssemblyPlan(
            $this->announced_kind,
            $this->announced_held_at->toDateTimeImmutable(),
            $this->announced_second_call_at?->toDateTimeImmutable(),
            $this->announced_place,
            $this->announced_online_url,
            $this->announced_status,
        );
    }

    /**
     * What members know from now on, with no notice waiting
     *
     * @param  AssemblyNoticeKind|null  $told  the notice they get; null when they count as told
     */
    public function announce(AssemblyPlan $plan, ?AssemblyNoticeKind $told = null): void
    {
        $this->fill([
            'announced_status' => $plan->status,
            'announced_kind' => $plan->kind,
            'announced_held_at' => $plan->heldAt,
            'announced_second_call_at' => $plan->secondCallAt,
            'announced_place' => $plan->place,
            'announced_online_url' => $plan->onlineUrl,
            'cancellation_told' => $told === AssemblyNoticeKind::Cancelled,
            'wait_id' => null,
            'due_at' => null,
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'announced_status' => AssemblyStatus::class,
            'announced_kind' => AssemblyKind::class,
            'announced_held_at' => 'datetime',
            'announced_second_call_at' => 'datetime',
            'cancellation_told' => 'boolean',
            'due_at' => 'datetime',
        ];
    }
}
