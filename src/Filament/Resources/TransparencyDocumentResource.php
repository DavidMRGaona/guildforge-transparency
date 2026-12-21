<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources;

use App\Application\Services\TimezoneServiceInterface;
use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use App\Domain\PrivateFiles\Exceptions\PrivateFileUnavailableException;
use App\Domain\PrivateFiles\PrivateFileKind;
use App\Domain\PrivateFiles\PrivateFileRefusal;
use App\Filament\Actions\RowDetailsAction;
use App\Filament\Impersonation\ReadOnlyActions;
use App\Filament\Resources\BaseResource;
use App\Filament\Support\PanelNavigationGroup;
use App\Http\Responses\PrivateFileResponder;
use App\Http\Rules\AcceptedPrivateFile;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Number;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Domain\DocumentRules;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Exceptions\DocumentNotFoundException;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\CreateTransparencyDocument;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\EditTransparencyDocument;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\ListTransparencyDocuments;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * «Asociación → Transparencia»: the archive of documents members read in `/transparencia`, managed
 * with `transparency.manage` (TransparencyDocumentPolicy). The module's other panel entries hang
 * from this one (`getNavigationParentItem()`). Files go to the core's private store through
 * DocumentServiceInterface: PDF and spreadsheets without macros, read from their bytes, 10 MB at
 * most; only their path, kind and size are kept.
 */
final class TransparencyDocumentResource extends BaseResource
{
    protected static ?string $model = TransparencyDocumentModel::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    // After members (10) and inventory (20)
    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'documentos-de-transparencia';

    protected static ?string $recordTitleAttribute = 'title';

    public const string DOWNLOAD_ACTION = 'download';

    public static function getNavigationGroup(): string
    {
        return PanelNavigationGroup::Association->getLabel();
    }

    /** The parent entry of the module's resources: «Transparencia» */
    public static function getNavigationLabel(): string
    {
        return self::text('navigation');
    }

    public static function getModelLabel(): string
    {
        return self::text('model.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return self::text('model.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(2)
                ->schema([
                    TextInput::make('title')
                        ->label(self::text('fields.title'))
                        ->required()
                        ->maxLength(DocumentRules::TITLE_MAX_LENGTH)
                        ->columnSpanFull(),

                    Select::make('type')
                        ->label(self::text('fields.type'))
                        ->options(DocumentType::options())
                        ->required()
                        ->native(false)
                        ->live(),

                    DatePicker::make('document_date')
                        ->label(self::text('fields.document_date'))
                        ->helperText(self::text('helpers.document_date'))
                        ->required()
                        ->native(false)
                        ->displayFormat('d/m/Y'),

                    TextInput::make('fiscal_year')
                        ->label(self::text('fields.fiscal_year'))
                        ->helperText(self::text('helpers.fiscal_year'))
                        ->integer()
                        ->minValue(DocumentRules::FISCAL_YEAR_MIN)
                        ->maxValue(static fn (): int => self::latestFiscalYear())
                        ->visible(static fn (Get $get): bool => self::needsFiscalYear($get('type')))
                        ->required(static fn (Get $get): bool => self::needsFiscalYear($get('type'))),

                    Textarea::make('description')
                        ->label(self::text('fields.description'))
                        ->helperText(self::text('helpers.description'))
                        ->maxLength(DocumentRules::DESCRIPTION_MAX_LENGTH)
                        ->rows(2)
                        ->columnSpanFull(),

                    ToggleButtons::make('status')
                        ->label(self::text('fields.status'))
                        ->helperText(self::text('helpers.status'))
                        ->options(DocumentStatus::options())
                        ->colors([DocumentStatus::Draft->value => 'gray', DocumentStatus::Published->value => 'success'])
                        ->default(DocumentStatus::Draft->value)
                        ->inline()
                        ->required()
                        ->columnSpanFull(),
                ]),

            Section::make(self::text('sections.file'))
                ->schema([
                    // Shown, never sent: what the archive keeps now
                    TextEntry::make('current_file')
                        ->label(self::text('fields.current_file'))
                        ->state(static fn (?TransparencyDocumentModel $record): string => $record instanceof TransparencyDocumentModel ? self::fileSummary($record) : '')
                        ->visibleOn('edit'),

                    FileUpload::make('file')
                        ->label(static fn (string $operation): string => self::text($operation === 'edit' ? 'fields.replacement_file' : 'fields.file'))
                        ->helperText(static fn (string $operation): string => self::text($operation === 'edit' ? 'helpers.replacement_file' : 'helpers.file', [
                            'kinds' => implode(', ', PrivateFileKind::labels(DocumentRules::acceptedKinds())),
                            'size' => PrivateFileRefusedException::megabytes(DocumentRules::MAX_BYTES),
                        ]))
                        ->required(static fn (string $operation): bool => $operation === 'create')
                        // The temporary file is handed to the private store, never to a public disk
                        ->storeFiles(false)
                        ->maxSize(intdiv(DocumentRules::MAX_BYTES, 1024))
                        ->rules([new AcceptedPrivateFile(DocumentRules::acceptedKinds(), DocumentRules::MAX_BYTES)]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label(self::text('fields.title'))
                    ->searchable()
                    ->sortable()
                    ->wrap(),

                TextColumn::make('status')
                    ->label(self::text('fields.status'))
                    ->badge()
                    ->formatStateUsing(static fn (DocumentStatus $state): string => $state->label())
                    ->color(static fn (DocumentStatus $state): string => $state === DocumentStatus::Published ? 'success' : 'gray'),

                TextColumn::make('document_date')
                    ->label(self::text('fields.document_date'))
                    ->date('d/m/Y')
                    ->sortable()
                    ->visibleFrom('sm'),

                TextColumn::make('type')
                    ->label(self::text('fields.type'))
                    ->formatStateUsing(static fn (DocumentType $state): string => $state->label())
                    ->visibleFrom('md'),

                TextColumn::make('fiscal_year')
                    ->label(self::text('fields.fiscal_year'))
                    ->placeholder('—')
                    ->sortable()
                    ->alignCenter()
                    ->visibleFrom('xl'),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(self::text('fields.type'))
                    ->options(DocumentType::options()),

                SelectFilter::make('fiscal_year')
                    ->label(self::text('fields.fiscal_year'))
                    ->options(static fn (): array => self::fiscalYearOptions()),

                SelectFilter::make('status')
                    ->label(self::text('fields.status'))
                    ->options(DocumentStatus::options()),
            ])
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    self::downloadAction(),
                    EditAction::make(),
                    self::deleteAction(DeleteAction::make()),
                ]),
            ])
            ->defaultSort('document_date', 'desc');
    }

    /**
     * Opens the file as members get it, drafts included, so the board checks it before publishing.
     * Reading changes nothing: allowed while impersonating in read-only mode.
     */
    public static function downloadAction(): Action
    {
        return ReadOnlyActions::allow(Action::make(self::DOWNLOAD_ACTION)
            ->label(self::text('actions.download'))
            ->icon('heroicon-o-arrow-down-tray')
            ->authorize(static fn (TransparencyDocumentModel $record): bool => self::canView($record))
            ->action(static fn (TransparencyDocumentModel $record): ?StreamedResponse => self::download($record)));
    }

    public static function download(TransparencyDocumentModel $record): ?StreamedResponse
    {
        try {
            return app(PrivateFileResponder::class)->respond($record->file_path, $record->file_kind, $record->title);
        } catch (PrivateFileRefusedException|PrivateFileUnavailableException $exception) {
            Log::warning('Transparency document could not be read from the private store', [
                'document_id' => $record->id,
                'exception' => $exception::class,
            ]);
            Notification::make()->title(self::text('notifications.download_failed'))->danger()->send();

            return null;
        }
    }

    /**
     * Deleting cannot be undone and takes the file with it: a dialog with a box to tick. When the
     * store refuses to let go of the file, nothing is deleted.
     */
    public static function deleteAction(DeleteAction $action): DeleteAction
    {
        return $action
            ->modalDescription(self::text('delete.description'))
            ->schema([
                Checkbox::make('confirmation')
                    ->label(self::text('delete.confirmation'))
                    ->accepted()
                    ->required(),
            ])
            ->failureNotificationTitle(self::text('delete.failed'))
            ->using(static function (Model $record, DeleteAction $action): bool {
                try {
                    app(DocumentServiceInterface::class)->delete((string) $record->getKey());
                } catch (DocumentNotFoundException) {
                    // Deleted meanwhile: what was asked for is done
                } catch (PrivateFileRefusedException $exception) {
                    // Trying again changes nothing while impersonating: say why instead
                    $action->failureNotificationTitle(self::text($exception->reason === PrivateFileRefusal::Impersonating ? 'delete.impersonating' : 'delete.failed'));

                    return false;
                }

                return true;
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTransparencyDocuments::route('/'),
            'create' => CreateTransparencyDocument::route('/create'),
            'edit' => EditTransparencyDocument::route('/{record}/edit'),
        ];
    }

    /** «PDF · 1,2 MB» */
    public static function fileSummary(TransparencyDocumentModel $record): string
    {
        return $record->file_kind->label().' · '.self::size($record->file_bytes);
    }

    /** «15 B», «12,5 kB», «1,2 MB», in the panel's language */
    private static function size(int $bytes): string
    {
        $locale = app()->getLocale();

        return match (true) {
            $bytes < 1024 => Number::format($bytes, locale: $locale).' B',
            $bytes < 1024 * 1024 => Number::format($bytes / 1024, maxPrecision: 1, locale: $locale).' kB',
            default => Number::format($bytes / (1024 * 1024), maxPrecision: 1, locale: $locale).' MB',
        };
    }

    private static function needsFiscalYear(mixed $type): bool
    {
        $type = is_string($type) ? DocumentType::tryFrom($type) : ($type instanceof DocumentType ? $type : null);

        return $type?->requiresFiscalYear() ?? false;
    }

    /** The same limit the service checks again (DocumentDataDTO) */
    private static function latestFiscalYear(): int
    {
        return DocumentRules::latestFiscalYear((int) app(TimezoneServiceInterface::class)->today()->format('Y'));
    }

    /**
     * @return array<int, string>
     */
    private static function fiscalYearOptions(): array
    {
        $options = [];
        $years = TransparencyDocumentModel::query()
            ->whereNotNull('fiscal_year')
            ->distinct()
            ->orderByDesc('fiscal_year')
            ->pluck('fiscal_year');

        foreach ($years as $year) {
            if (is_numeric($year)) {
                $options[(int) $year] = (string) $year;
            }
        }

        return $options;
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private static function text(string $key, array $replace = []): string
    {
        return (string) __('transparency::messages.documents.'.$key, $replace);
    }
}
