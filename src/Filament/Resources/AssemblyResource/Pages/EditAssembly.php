<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\AssemblyResource\Pages;

use App\Application\Services\TimezoneServiceInterface;
use App\Filament\Concerns\HasKnowledgeGuideAction;
use Carbon\Exceptions\InvalidFormatException;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Filament\Resources\AssemblyResource;
use Modules\Transparency\Filament\Support\SilentNotice;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;

/**
 * The status is written only when the form changed it, and only while the stored one is still the
 * one this page loaded: somebody cancelling the assembly meanwhile from the table is never undone
 * by a save of an older form, which would call it again without the box. The dates are written only
 * when the form changed them too: one somebody else set meanwhile stays, so an older form never parts
 * the two calls.
 */
final class EditAssembly extends EditRecord
{
    use HasKnowledgeGuideAction;

    protected static string $resource = AssemblyResource::class;

    /** Each date of the form and how it is compared: as people read it, in the display zone */
    private const array DATES = ['held_at' => 'Y-m-d H:i', 'second_call_at' => 'Y-m-d H:i', 'proposals_until' => 'Y-m-d'];

    /** The status as this page loaded it (or last saved or changed it) */
    #[Locked]
    public ?string $loadedStatus = null;

    /**
     * The dates there were when this page last looked at them: loaded, saved or tried to save. A field
     * that still holds its own has not been touched.
     *
     * @var array<string, string|null>
     */
    #[Locked]
    public array $loadedDates = [];

    /** The status the form asks for, when it differs from the loaded one */
    private ?string $requestedStatus = null;

    protected function afterFill(): void
    {
        $this->rememberStatus();
        $this->rememberDates();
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
     * So the rules compare what is typed with what is stored now, which is what will be beside it
     */
    protected function beforeValidate(): void
    {
        $this->showStoredDates();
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

        foreach (array_keys(self::DATES) as $field) {
            if ($this->isUntouched($field)) {
                unset($data[$field]);
            }
        }

        return AssemblyResource::normalise($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return AssemblyResource::saving(SilentNotice::isTicked($this->data), fn (): Model => $this->saveWithStatus($record, $data));
        } catch (ValidationException $exception) {
            $this->showStoredDates();

            throw $exception;
        }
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

        if ($record instanceof AssemblyModel) {
            $this->refuseWhatNoLongerFits($record);
        }

        return $record;
    }

    protected function afterSave(): void
    {
        // The next save starts unticked again
        $this->data[SilentNotice::FIELD] = false;
        $this->refreshFormData(['status', ...array_keys(self::DATES)]);
        $this->rememberStatus();
        $this->rememberDates();
    }

    /**
     * Another page changed the assembly since this save was checked, and with what this form saves its
     * dates or its status no longer fit: the whole save is undone.
     *
     * @throws ValidationException
     */
    private function refuseWhatNoLongerFits(AssemblyModel $record): void
    {
        [$field, $error] = match (true) {
            AssemblyResource::isHeldTooSoon($record) => ['status', 'held_not_started'],
            AssemblyResource::isSecondCallTooSoon($record) => ['second_call_at', 'second_call_at'],
            AssemblyResource::takesProposalsTooLong($record) => ['proposals_until', 'proposals_until'],
            default => [null, null],
        };

        if ($field !== null) {
            throw ValidationException::withMessages(['data.'.$field => __('transparency::messages.assemblies.validation.'.$error)]);
        }
    }

    /**
     * The dates stored now, in the fields nobody has touched here: another page may have changed them.
     * From then on, a field holds a change only when it differs from them.
     */
    private function showStoredDates(): void
    {
        $record = AssemblyModel::query()->find($this->getRecord()->getKey());

        if (! $record instanceof AssemblyModel) {
            return;
        }

        foreach (array_keys(self::DATES) as $field) {
            if ($this->isUntouched($field)) {
                $this->data[$field] = $this->displayed($record, $field, $field === 'proposals_until' ? 'Y-m-d' : 'Y-m-d H:i:s');
            }

            $this->loadedDates[$field] = $this->stored($record, $field);
        }
    }

    private function isUntouched(string $field): bool
    {
        $date = $this->data[$field] ?? null;

        try {
            $held = is_string($date) && $date !== '' ? Carbon::parse($date)->format(self::DATES[$field]) : null;
        } catch (InvalidFormatException) {
            // Whatever it is, the rules refuse it
            return false;
        }

        return $held === ($this->loadedDates[$field] ?? null);
    }

    private function rememberDates(): void
    {
        $record = $this->getRecord();

        foreach (array_keys(self::DATES) as $field) {
            $this->loadedDates[$field] = $record instanceof AssemblyModel ? $this->stored($record, $field) : null;
        }
    }

    private function stored(AssemblyModel $record, string $field): ?string
    {
        return $this->displayed($record, $field, self::DATES[$field]);
    }

    /** An instant in the display zone, and a calendar day as it is */
    private function displayed(AssemblyModel $record, string $field, string $format): ?string
    {
        $date = $record->getAttribute($field);

        return match (true) {
            ! $date instanceof Carbon => null,
            $field === 'proposals_until' => $date->format($format),
            default => app(TimezoneServiceInterface::class)->toDisplayWallTime($date, $format),
        };
    }

    private function rememberStatus(): void
    {
        $status = $this->getRecord()->getRawOriginal('status');
        $this->loadedStatus = is_string($status) ? $status : null;
    }
}
