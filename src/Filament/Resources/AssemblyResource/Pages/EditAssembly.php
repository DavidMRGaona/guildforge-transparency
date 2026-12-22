<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\AssemblyResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Filament\Resources\AssemblyResource;
use Modules\Transparency\Filament\Support\SilentNotice;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;

/**
 * The status is written only when the form changed it, and only while the stored one is still the
 * one this page loaded: somebody cancelling the assembly meanwhile from the table is never undone
 * by a save of an older form, which would call it again without the box. The last day for proposals
 * is written only when the form changed it too: one somebody else set meanwhile stays.
 */
final class EditAssembly extends EditRecord
{
    use HasKnowledgeGuideAction;

    protected static string $resource = AssemblyResource::class;

    /** The status as this page loaded it (or last saved or changed it) */
    #[Locked]
    public ?string $loadedStatus = null;

    /** The last day for proposals as this page loaded it, `Y-m-d` */
    #[Locked]
    public ?string $loadedProposalsUntil = null;

    /** The status the form asks for, when it differs from the loaded one */
    private ?string $requestedStatus = null;

    protected function afterFill(): void
    {
        $this->rememberStatus();
        $this->loadedProposalsUntil = $this->storedProposalsUntil($this->getRecord());
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([
            AssemblyResource::addMinutesAction(),
            AssemblyResource::cancelAction()->after(function (): void {
                $this->refreshFormData(['status']);
                $this->rememberStatus();
            }),
            AssemblyResource::deleteAction(DeleteAction::make()),
            $this->knowledgeGuideAction('transparency.panel.assemblies'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $status = $data['status'] ?? null;
        $this->requestedStatus = is_string($status) && $status !== $this->loadedStatus ? $status : null;
        unset($data['status']);

        $until = $data['proposals_until'] ?? null;

        if ((is_string($until) && $until !== '' ? substr($until, 0, 10) : null) === $this->loadedProposalsUntil) {
            unset($data['proposals_until']);
        }

        return AssemblyResource::normalise($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return AssemblyResource::saving(SilentNotice::isTicked($this->data), fn (): Model => $this->saveWithStatus($record, $data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveWithStatus(Model $record, array $data): Model
    {
        $record = parent::handleRecordUpdate($record, $data);
        $from = AssemblyStatus::tryFrom((string) $this->loadedStatus);
        $to = AssemblyStatus::tryFrom((string) $this->requestedStatus);

        if ($to instanceof AssemblyStatus
            && (! $from instanceof AssemblyStatus || ! AssemblyResource::changeStatus((string) $record->getKey(), $from, $to))) {
            Notification::make()
                ->title(__('transparency::messages.assemblies.status_changed_meanwhile'))
                ->warning()
                ->persistent()
                ->send();
        }

        $record->refresh();

        // Marked as held from another page since this one was opened: the whole save is undone
        if ($record instanceof AssemblyModel && AssemblyResource::isHeldTooSoon($record)) {
            throw ValidationException::withMessages(['data.status' => __('transparency::messages.assemblies.validation.held_not_started')]);
        }

        // Set from another page and later than the day this form moves the assembly to: the save is
        // undone too, and the form shows the date it has now
        if ($record instanceof AssemblyModel && AssemblyResource::takesProposalsTooLong($record)) {
            $this->loadedProposalsUntil = $this->storedProposalsUntil($record);
            $this->data['proposals_until'] = $this->loadedProposalsUntil;

            throw ValidationException::withMessages(['data.proposals_until' => __('transparency::messages.assemblies.validation.proposals_until')]);
        }

        return $record;
    }

    protected function afterSave(): void
    {
        // The next save starts unticked again
        $this->data[SilentNotice::FIELD] = false;
        $this->refreshFormData(['status', 'proposals_until']);
        $this->rememberStatus();
        $this->loadedProposalsUntil = $this->storedProposalsUntil($this->getRecord());
    }

    private function storedProposalsUntil(Model $record): ?string
    {
        return $record instanceof AssemblyModel ? $record->proposals_until?->format('Y-m-d') : null;
    }

    private function rememberStatus(): void
    {
        $status = $this->getRecord()->getRawOriginal('status');
        $this->loadedStatus = is_string($status) ? $status : null;
    }
}
