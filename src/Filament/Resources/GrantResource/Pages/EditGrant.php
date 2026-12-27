<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\GrantResource\Pages;

use App\Application\Association\Grants\Enums\ReceivedGrantsOutcome;
use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Modules\Transparency\Application\Services\FollowedGrantsInterface;
use Modules\Transparency\Domain\Enums\GrantFollowRefusal;
use Modules\Transparency\Filament\Resources\GrantResource;
use Modules\Transparency\Filament\Support\TreasuryGrantActions;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;

final class EditGrant extends EditRecord
{
    use HasKnowledgeGuideAction;

    protected static string $resource = GrantResource::class;

    /**
     * Who said what was received when the form was filled: an old form must not give back to the
     * treasury what somebody has written since
     *
     * @var array<string, string|int|bool|null>
     */
    #[Locked]
    public array $receivedSeen = [];

    protected function afterFill(): void
    {
        $this->receivedSeen = $this->receivedSaid($this->getRecord());
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): Model {
            $now = GrantModel::query()->whereKey($record->getKey())->lockForUpdate()->first();

            if (! $now instanceof GrantModel || $this->receivedSaid($now) !== $this->receivedSeen) {
                Notification::make()->danger()->title(GrantFollowRefusal::RecordChanged->message())->send();

                throw new Halt;
            }

            return parent::handleRecordUpdate($record, $data);
        });
    }

    /**
     * What was received is the treasury's again: read now, and not left as somebody wrote it until the
     * next hour
     */
    protected function afterSave(): void
    {
        $grant = $this->getRecord();

        if ($grant instanceof GrantModel && $grant->followsTreasury() && ! $grant->received_by_hand && $grant->wasChanged('received_by_hand')) {
            if (app(FollowedGrantsInterface::class)->refresh()->outcome !== ReceivedGrantsOutcome::Read) {
                TreasuryGrantActions::sayUnread();
            }

            $grant->refresh();
            $this->refreshFormData(GrantModel::AMOUNTS);
        }

        $this->receivedSeen = $this->receivedSaid($grant);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([GrantResource::deleteAction(DeleteAction::make()), $this->knowledgeGuideAction('transparency.panel.grants')]);
    }

    /**
     * The amount only when somebody wrote it: the treasury's changes by itself
     *
     * @return array<string, string|int|bool|null>
     */
    private function receivedSaid(Model $grant): array
    {
        return $grant instanceof GrantModel ? [
            'module' => $grant->source_module,
            'grant' => $grant->source_grant_id,
            'by_hand' => $grant->received_by_hand,
            'cents' => $grant->followsTreasury() && ! $grant->received_by_hand ? null : $grant->received_cents,
        ] : [];
    }
}
