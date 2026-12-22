<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Support;

use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use Closure;
use DateTimeImmutable;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Checkbox;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\RuleVersionStatus;
use Modules\Transparency\Domain\Exceptions\RuleVersionNotFoundException;
use Modules\Transparency\Domain\Exceptions\RuleVersionRefusedException;
use Modules\Transparency\Filament\Resources\RuleVersionResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;

/**
 * The status changes of a version of the rules, in the table's ⋯ menu and on the edit page. Each
 * is shown only from the statuses it starts from and runs through RuleVersionServiceInterface,
 * which checks again; a refusal says why in a notice and keeps the dialog open. Those that cannot
 * be undone (into force, repealed, deleted) ask for a box to be ticked.
 */
final class RuleVersionActions
{
    /**
     * @return list<Action>
     */
    public static function all(): array
    {
        return [self::propose(), self::withdraw(), self::bringIntoForce(), self::repeal(), self::recordAsRepealed(), ...RuleVersionCopyActions::all(), self::delete()];
    }

    public static function propose(): Action
    {
        return Action::make('propose')
            ->label(self::text('propose.label'))
            ->icon('heroicon-o-megaphone')
            ->authorize('update')
            ->visible(static fn (RuleVersionModel $record): bool => $record->status === RuleVersionStatus::Draft)
            ->modalHeading(self::text('propose.heading'))
            ->modalDescription(self::text('propose.description'))
            ->modalSubmitActionLabel(self::text('propose.submit'))
            ->schema([
                RuleVersionResource::datePicker('assembly_on')->helperText(RuleVersionResource::text('helpers.assembly_on'))->required(),
                SilentNotice::box('publish'),
            ])
            ->action(static fn (RuleVersionModel $record, array $data, Action $action, Component $livewire) => self::run(
                $action,
                $livewire,
                $record,
                self::text('propose.done'),
                static function (RuleVersionServiceInterface $service) use ($record, $data): void {
                    $service->propose($record->id, self::date($data['assembly_on']), SilentNotice::isTicked($data));
                },
            ));
    }

    public static function withdraw(): Action
    {
        return Action::make('withdraw')
            ->label(self::text('withdraw.label'))
            ->icon('heroicon-o-arrow-uturn-left')
            ->authorize('update')
            ->visible(static fn (RuleVersionModel $record): bool => $record->status === RuleVersionStatus::Proposed)
            ->requiresConfirmation()
            ->modalHeading(self::text('withdraw.heading'))
            ->modalDescription(self::text('withdraw.description'))
            ->action(static fn (RuleVersionModel $record, Action $action, Component $livewire) => self::run(
                $action,
                $livewire,
                $record,
                self::text('withdraw.done'),
                static function (RuleVersionServiceInterface $service) use ($record): void {
                    $service->withdraw($record->id);
                },
            ));
    }

    public static function bringIntoForce(): Action
    {
        return Action::make('bringIntoForce')
            ->label(self::text('bring_into_force.label'))
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->authorize('update')
            ->visible(static fn (RuleVersionModel $record): bool => in_array($record->status, [RuleVersionStatus::Draft, RuleVersionStatus::Proposed], true))
            ->modalHeading(self::text('bring_into_force.heading'))
            ->modalDescription(static function (RuleVersionModel $record): string {
                $current = RuleVersionModel::query()
                    ->where('kind', $record->kind->value)
                    ->where('status', RuleVersionStatus::InForce->value)
                    ->value('name');

                return is_string($current)
                    ? self::text('bring_into_force.replaces', ['name' => $current])
                    : self::text('bring_into_force.first');
            })
            ->modalSubmitActionLabel(self::text('bring_into_force.submit'))
            ->schema(static fn (RuleVersionModel $record): array => [
                RuleVersionResource::datePicker('approved_on')->required(),
                ...($record->kind->isRegistered() ? [RuleVersionResource::datePicker('registered_on')->helperText(RuleVersionResource::text('helpers.registered_on'))] : []),
                SilentNotice::box('publish'),
                self::confirmation(),
            ])
            ->action(static fn (RuleVersionModel $record, array $data, Action $action, Component $livewire) => self::run(
                $action,
                $livewire,
                $record,
                self::text('bring_into_force.done'),
                static function (RuleVersionServiceInterface $service) use ($record, $data): void {
                    $service->bringIntoForce(
                        $record->id,
                        self::date($data['approved_on']),
                        self::optionalDate($data['registered_on'] ?? null),
                        SilentNotice::isTicked($data),
                    );
                },
            ));
    }

    public static function repeal(): Action
    {
        return Action::make('repeal')
            ->label(self::text('repeal.label'))
            ->icon('heroicon-o-archive-box-x-mark')
            ->color('danger')
            ->authorize('update')
            ->visible(static fn (RuleVersionModel $record): bool => $record->status === RuleVersionStatus::InForce)
            ->modalHeading(self::text('repeal.heading'))
            ->modalDescription(self::text('repeal.description'))
            ->modalSubmitActionLabel(self::text('repeal.submit'))
            ->schema([
                RuleVersionResource::datePicker('repealed_on')->required(),
                self::confirmation(),
            ])
            ->action(static fn (RuleVersionModel $record, array $data, Action $action, Component $livewire) => self::run(
                $action,
                $livewire,
                $record,
                self::text('repeal.done'),
                static function (RuleVersionServiceInterface $service) use ($record, $data): void {
                    $service->repeal($record->id, self::date($data['repealed_on']));
                },
            ));
    }

    public static function recordAsRepealed(): Action
    {
        return Action::make('recordAsRepealed')
            ->label(self::text('record_as_repealed.label'))
            ->icon('heroicon-o-archive-box')
            ->authorize('update')
            ->visible(static fn (RuleVersionModel $record): bool => $record->status === RuleVersionStatus::Draft)
            ->modalHeading(self::text('record_as_repealed.heading'))
            ->modalDescription(self::text('record_as_repealed.description'))
            ->modalSubmitActionLabel(self::text('record_as_repealed.submit'))
            ->schema(static fn (RuleVersionModel $record): array => [
                RuleVersionResource::datePicker('approved_on')->required(),
                ...($record->kind->isRegistered() ? [RuleVersionResource::datePicker('registered_on')] : []),
                RuleVersionResource::datePicker('repealed_on')->required(),
                self::confirmation(),
            ])
            ->action(static fn (RuleVersionModel $record, array $data, Action $action, Component $livewire) => self::run(
                $action,
                $livewire,
                $record,
                self::text('record_as_repealed.done'),
                static function (RuleVersionServiceInterface $service) use ($record, $data): void {
                    $service->recordAsRepealed(
                        $record->id,
                        self::date($data['approved_on']),
                        self::date($data['repealed_on']),
                        self::optionalDate($data['registered_on'] ?? null),
                    );
                },
            ));
    }

    /**
     * Only drafts and proposals (RuleVersionPolicy::delete()); the service checks again.
     */
    public static function delete(): DeleteAction
    {
        return DeleteAction::make()
            ->modalDescription(self::text('delete.description'))
            ->schema([self::confirmation()])
            ->using(static function (Model $record, DeleteAction $action): bool {
                try {
                    app(RuleVersionServiceInterface::class)->delete((string) $record->getKey());
                } catch (RuleVersionRefusedException $exception) {
                    Notification::make()->danger()->title($exception->reason->message())->send();
                    $action->halt();
                } catch (PrivateFileRefusedException $exception) {
                    // The copy could not be let go of (while impersonating): nothing was deleted
                    Notification::make()->danger()->title($exception->userMessage())->send();
                    $action->halt();
                } catch (RuleVersionNotFoundException) {
                    // Already gone: nothing left to delete
                }

                return true;
            });
    }

    /**
     * @param  Closure(RuleVersionServiceInterface): void  $change
     */
    private static function run(Action $action, Component $livewire, RuleVersionModel $record, string $done, Closure $change): void
    {
        try {
            $change(app(RuleVersionServiceInterface::class));
        } catch (RuleVersionRefusedException $exception) {
            Notification::make()->danger()->title($exception->reason->message())->send();
            $action->halt();
        } catch (RuleVersionNotFoundException) {
            Notification::make()->danger()->title(self::text('not_found'))->send();
            $action->halt();
        }

        Notification::make()->success()->title($done)->send();

        // The edit page shows the new status and its dates at once
        if ($livewire instanceof EditRecord) {
            $record->refresh();
            $livewire->refreshFormData(['assembly_on', 'approved_on', 'registered_on', 'repealed_on']);
        }
    }

    private static function confirmation(): Checkbox
    {
        return Checkbox::make('confirmation')
            ->label(self::text('confirmation'))
            ->accepted()
            ->required();
    }

    private static function date(mixed $value): DateTimeImmutable
    {
        return new DateTimeImmutable(is_string($value) ? $value : 'invalid');
    }

    private static function optionalDate(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) && $value !== '' ? new DateTimeImmutable($value) : null;
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private static function text(string $key, array $replace = []): string
    {
        return (string) __('transparency::messages.rules.actions.'.$key, $replace);
    }
}
