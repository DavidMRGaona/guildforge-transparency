<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\AssemblyResource\Pages;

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
 * by a save of an older form, which would call it again without the box.
 */
final class EditAssembly extends EditRecord
{
    protected static string $resource = AssemblyResource::class;

    /** The status as this page loaded it (or last saved or changed it) */
    #[Locked]
    public ?string $loadedStatus = null;

    /** The status the form asks for, when it differs from the loaded one */
    private ?string $requestedStatus = null;

    protected function afterFill(): void
    {
        $this->rememberStatus();
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            AssemblyResource::addMinutesAction(),
            AssemblyResource::cancelAction()->after(function (): void {
                $this->refreshFormData(['status']);
                $this->rememberStatus();
            }),
            AssemblyResource::deleteAction(DeleteAction::make()),
        ];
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

        return $record;
    }

    protected function afterSave(): void
    {
        // The next save starts unticked again
        $this->data[SilentNotice::FIELD] = false;
        $this->refreshFormData(['status']);
        $this->rememberStatus();
    }

    private function rememberStatus(): void
    {
        $status = $this->getRecord()->getRawOriginal('status');
        $this->loadedStatus = is_string($status) ? $status : null;
    }
}
