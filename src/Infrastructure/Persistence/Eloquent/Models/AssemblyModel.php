<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Transparency\Domain\AssemblyRules;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Notices\AssemblyPlan;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Concerns\RecordsVisibleChanges;

/**
 * A general assembly of the association.
 *
 * @property string $id
 * @property AssemblyKind $kind
 * @property Carbon $held_at an instant, stored in the storage zone
 * @property Carbon|null $second_call_at an instant after $held_at; null when it has no second call
 * @property string|null $place
 * @property string|null $online_url
 * @property list<string> $agenda
 * @property string|null $notice_document_id
 * @property AssemblyStatus $status
 * @property Carbon|null $proposals_until last calendar day, included, members' proposals for the agenda go to it
 * @property int $schedule_sequence changes of date, time, second call, place or link so far (iCalendar's SEQUENCE)
 * @property Carbon|null $visible_changed_at when what members read of it last changed
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransparencyDocumentModel|null $noticeDocument
 * @property-read Collection<int, TransparencyDocumentModel> $minutes
 */
final class AssemblyModel extends Model
{
    use HasUuids;
    use RecordsVisibleChanges;
    use StoresInstantsInStorageTimezone;

    protected $table = 'transparency_assemblies';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['kind', 'held_at', 'second_call_at', 'place', 'online_url', 'agenda', 'notice_document_id', 'status', 'proposals_until'];

    /**
     * Written only by the model itself, never from a form
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['schedule_sequence' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AssemblyKind::class,
            'held_at' => 'datetime',
            'second_call_at' => 'datetime',
            'agenda' => 'array',
            'status' => AssemblyStatus::class,
            'schedule_sequence' => 'integer',
            'proposals_until' => 'date:Y-m-d',
        ];
    }

    /**
     * Every change of date, time, second call, place or link raises the sequence in the same save
     * (iCalendar's SEQUENCE, as the core's events do, core#1027), so a calendar importing the file
     * again updates its copy.
     * Deleted, the proposals sent for it keep its kind, date and status as they are now: moved since,
     * they would name the day it no longer had.
     */
    protected static function booted(): void
    {
        self::updating(static function (self $assembly): void {
            if ($assembly->isDirty(['held_at', 'second_call_at', 'place', 'online_url'])) {
                $assembly->schedule_sequence += 1;
            }
        });

        self::deleting(static function (self $assembly): void {
            AgendaProposalModel::query()->where('assembly_id', $assembly->id)->update([
                'assembly_kind' => $assembly->getRawOriginal('kind'),
                'assembly_held_at' => $assembly->getRawOriginal('held_at'),
                'assembly_status' => $assembly->getRawOriginal('status'),
            ]);
        });
    }

    /** As it was stored before the save running, for the model's own events */
    public function planBefore(): AssemblyPlan
    {
        return (new self)->setRawAttributes($this->getRawOriginal())->plan();
    }

    /** What members are told of it when it changes */
    public function plan(): AssemblyPlan
    {
        return new AssemblyPlan(
            $this->kind,
            $this->held_at->toDateTimeImmutable(),
            $this->second_call_at?->toDateTimeImmutable(),
            AssemblyRules::place($this->place),
            AssemblyRules::onlineUrl($this->online_url),
            $this->status,
        );
    }

    /**
     * @return BelongsTo<TransparencyDocumentModel, $this>
     */
    public function noticeDocument(): BelongsTo
    {
        return $this->belongsTo(TransparencyDocumentModel::class, 'notice_document_id');
    }

    /**
     * The minutes of its session, drafts included: whoever shows them to members asks for the
     * published ones only.
     *
     * @return HasMany<TransparencyDocumentModel, $this>
     */
    public function minutes(): HasMany
    {
        return $this->hasMany(TransparencyDocumentModel::class, 'assembly_id')->where('type', DocumentType::Minutes->value);
    }

    /**
     * Still to come from an instant on (a storage-zone bound): the one rule for the portal and the
     * panel. The last call decides, the second one if it has it, only while the assembly is called: once
     * held or cancelled there is no second call to wait for.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function stillToCome(Builder $query, DateTimeInterface $from): Builder
    {
        return $query->where(static fn (Builder $call): Builder => $call
            ->where('held_at', '>=', $from)
            ->orWhere(static fn (Builder $second): Builder => $second
                ->where('status', AssemblyStatus::Called->value)
                ->where('second_call_at', '>=', $from)));
    }

    /**
     * Over before that instant: exactly those that are not still to come
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function alreadyPast(Builder $query, DateTimeInterface $before): Builder
    {
        return $query->where('held_at', '<', $before)->where(static fn (Builder $call): Builder => $call
            ->where('status', '!=', AssemblyStatus::Called->value)
            ->orWhereNull('second_call_at')
            ->orWhere('second_call_at', '<', $before));
    }

    protected function changesWhatMembersRead(): bool
    {
        return $this->isDirty(['kind', 'held_at', 'place', 'agenda', 'status'])
            // Once held, neither its second call nor the link to attend it online is shown any more
            || ($this->status !== AssemblyStatus::Held && $this->isDirty(['second_call_at', 'online_url']))
            || TransparencyDocumentModel::linkChangesWhatMembersRead($this, 'notice_document_id');
    }
}
