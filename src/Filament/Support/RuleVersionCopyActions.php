<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Support;

use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use App\Domain\PrivateFiles\Exceptions\PrivateFileUnavailableException;
use App\Filament\Impersonation\ReadOnlyActions;
use App\Http\Responses\PrivateFileResponder;
use App\Http\Rules\AcceptedPrivateFile;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\RuleVersionStatus;
use Modules\Transparency\Domain\Exceptions\RuleVersionNotFoundException;
use Modules\Transparency\Domain\Exceptions\RuleVersionRefusedException;
use Modules\Transparency\Domain\RuleCopyRules;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The PDF of a version's certified or registered copy, from the panel: upload (not for proposals,
 * which are not approved yet; replacing the one there was asks for the box to tick, since that file
 * goes), download and remove (a dialog with the box). Every write goes through
 * RuleVersionServiceInterface; its refusals and the store's are said in a notice.
 */
final class RuleVersionCopyActions
{
    /**
     * @return list<Action>
     */
    public static function all(): array
    {
        return [self::attach(), self::download(), self::remove()];
    }

    public static function attach(): Action
    {
        return Action::make('attachCopy')
            ->label(static fn (RuleVersionModel $record): string => self::text($record->copy_path === null ? 'attach' : 'replace'))
            ->icon('heroicon-o-arrow-up-tray')
            ->authorize('update')
            ->visible(static fn (RuleVersionModel $record): bool => $record->status !== RuleVersionStatus::Proposed)
            ->modalDescription(static fn (RuleVersionModel $record): string => self::text(
                $record->copy_path === null ? 'attach_description' : 'replace_description',
                ['size' => self::maxSize()],
            ))
            ->schema([
                FileUpload::make('copy')
                    ->label(self::text('file'))
                    ->required()
                    // The temporary file is handed to the private store, never to a public disk
                    ->storeFiles(false)
                    ->acceptedFileTypes(['application/pdf'])
                    ->maxSize(intdiv(RuleCopyRules::MAX_BYTES, 1024))
                    ->rules([new AcceptedPrivateFile(RuleCopyRules::acceptedKinds(), RuleCopyRules::MAX_BYTES)]),
                self::confirmation()
                    ->visible(static fn (?RuleVersionModel $record): bool => $record?->copy_path !== null),
            ])
            ->action(static function (RuleVersionModel $record, array $data, Action $action): void {
                $path = DocumentFormData::uploadedPath($data['copy'] ?? null);

                if ($path === null) {
                    Notification::make()->danger()->title(self::text('not_a_file'))->send();
                    $action->halt();
                }

                self::run($action, static function (RuleVersionServiceInterface $service) use ($record, $path): void {
                    $service->attachCopy($record->id, (string) $path);
                });
                Notification::make()->success()->title(self::text('attached'))->send();
                $record->refresh();
            });
    }

    public static function download(): Action
    {
        return ReadOnlyActions::allow(Action::make('downloadCopy')
            ->label(self::text('download'))
            ->icon('heroicon-o-arrow-down-tray')
            ->authorize('view')
            ->visible(static fn (RuleVersionModel $record): bool => $record->copy_path !== null)
            ->action(static function (RuleVersionModel $record): ?StreamedResponse {
                try {
                    return app(PrivateFileResponder::class)->respond(
                        (string) $record->copy_path,
                        RuleCopyRules::acceptedKinds()[0],
                        RuleCopyRules::downloadName($record->kind, $record->name),
                    );
                } catch (PrivateFileRefusedException|PrivateFileUnavailableException $exception) {
                    Log::warning('Transparency rules copy could not be read from the private store', [
                        'rule_version_id' => $record->id,
                        'exception' => $exception::class,
                    ]);
                    Notification::make()->danger()->title(self::text('download_failed'))->send();

                    return null;
                }
            }));
    }

    public static function remove(): Action
    {
        return Action::make('removeCopy')
            ->label(self::text('remove'))
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->authorize('update')
            ->visible(static fn (RuleVersionModel $record): bool => $record->copy_path !== null)
            ->modalDescription(self::text('remove_description'))
            ->schema([self::confirmation()])
            ->action(static function (RuleVersionModel $record, Action $action): void {
                self::run($action, static function (RuleVersionServiceInterface $service) use ($record): void {
                    $service->removeCopy($record->id);
                });
                Notification::make()->success()->title(self::text('removed'))->send();
                $record->refresh();
            });
    }

    /**
     * @param  callable(RuleVersionServiceInterface): void  $change
     */
    private static function run(Action $action, callable $change): void
    {
        try {
            $change(app(RuleVersionServiceInterface::class));
        } catch (PrivateFileRefusedException $exception) {
            Notification::make()->danger()->title($exception->userMessage())->send();
            $action->halt();
        } catch (PrivateFileUnavailableException) {
            Notification::make()->danger()->title((string) __('validation.private_file_unavailable'))->send();
            $action->halt();
        } catch (RuleVersionRefusedException $exception) {
            Notification::make()->danger()->title($exception->reason->message())->send();
            $action->halt();
        } catch (RuleVersionNotFoundException) {
            Notification::make()->danger()->title((string) __('transparency::messages.rules.actions.not_found'))->send();
            $action->halt();
        }
    }

    /** The box to tick before a file goes for good */
    private static function confirmation(): Checkbox
    {
        return Checkbox::make('confirmation')
            ->label((string) __('transparency::messages.rules.actions.confirmation'))
            ->accepted()
            ->required();
    }

    private static function maxSize(): string
    {
        return PrivateFileRefusedException::megabytes(RuleCopyRules::MAX_BYTES);
    }

    /**
     * @param  array<string, string>  $replace
     */
    private static function text(string $key, array $replace = []): string
    {
        return (string) __('transparency::messages.rules.copy.actions.'.$key, $replace);
    }
}
