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
use Filament\Forms\Components\Hidden;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Modules\Transparency\Application\DTOs\DocumentTypeDTO;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Domain\DocumentRules;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\MinutesApproval;
use Modules\Transparency\Domain\Exceptions\DocumentNotFoundException;
use Modules\Transparency\Domain\Exceptions\DocumentRefusedException;
use Modules\Transparency\Filament\Concerns\CapitalisesListHeading;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\CreateTransparencyDocument;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\EditTransparencyDocument;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\ListTransparencyDocuments;
use Modules\Transparency\Filament\Support\FileSize;
use Modules\Transparency\Filament\Support\SilentNotice;
use Modules\Transparency\Filament\Support\VisibleTextRule;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * «Asociación → Transparencia»: the archive of documents members read in `/transparencia`, managed
 * with `transparency.manage` (TransparencyDocumentPolicy). The module's other entries in this group
 * hang from this one (`getNavigationParentItem()`); the types of document are among the catalogues.
 * Files go to the core's private store through DocumentServiceInterface: PDF and spreadsheets
 * without macros, read from their bytes, 10 MB at most; only their path, kind and size are kept.
 */
final class TransparencyDocumentResource extends BaseResource
{
    use CapitalisesListHeading;

    protected static ?string $model = TransparencyDocumentModel::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    // After members (10) and inventory (20)
    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'documentos-de-transparencia';

    protected static ?string $recordTitleAttribute = 'title';

    /** With more types, the lists they are chosen from can be searched */
    private const int TYPES_WITHOUT_SEARCH = 8;

    public const string DOWNLOAD_ACTION = 'download';

    public const string APPROVE_ACTION = 'approveMinutes';

    public const string WITHDRAW_APPROVAL_ACTION = 'withdrawApproval';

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
                        ->rules([new VisibleTextRule])
                        ->columnSpanFull(),

                    Select::make('type')
                        ->label(self::text('fields.type'))
                        // The ones in use, and the one the document already has
                        ->options(static fn (?TransparencyDocumentModel $record): array => self::typeOptions($record))
                        ->searchable(static fn (?TransparencyDocumentModel $record): bool => count(self::typeOptions($record)) > self::TYPES_WITHOUT_SEARCH)
                        ->required()
                        ->native(false)
                        // Approved minutes stay minutes: the service refuses it too
                        ->disabled(static fn (?TransparencyDocumentModel $record): bool => self::isApproved($record))
                        ->helperText(static fn (Get $get, ?TransparencyDocumentModel $record): ?string => self::isApproved($record) ? self::text('approval.type_locked') : self::aboutType($get('type')))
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
                        ->rules([new VisibleTextRule])
                        ->rows(2)
                        ->columnSpanFull(),

                    Select::make('assembly_id')
                        ->label(self::text('approval.fields.assembly'))
                        ->helperText(self::text('approval.helpers.assembly'))
                        ->options(static fn (?TransparencyDocumentModel $record): array => self::assemblyOptions($record?->assembly_id))
                        ->in(static fn (?TransparencyDocumentModel $record): array => array_keys(self::assemblyOptions($record?->assembly_id)))
                        ->native(false)
                        ->searchable()
                        ->nullable()
                        ->visible(static fn (Get $get): bool => self::isMinutes($get('type')))
                        ->columnSpanFull(),

                    TextEntry::make('approval_summary')
                        ->label(self::text('approval.fields.summary'))
                        ->state(static fn (?TransparencyDocumentModel $record): string => $record instanceof TransparencyDocumentModel ? self::approvalSummary($record) : '')
                        ->visible(static fn (string $operation, ?Model $record): bool => $operation === 'edit'
                            && $record instanceof TransparencyDocumentModel
                            && $record->approval() instanceof MinutesApproval)
                        ->columnSpanFull(),

                    ToggleButtons::make('status')
                        ->label(self::text('fields.status'))
                        ->helperText(self::text('helpers.status'))
                        ->options(DocumentStatus::options())
                        ->colors([DocumentStatus::Draft->value => DocumentStatus::Draft->colour(), DocumentStatus::Published->value => DocumentStatus::Published->colour()])
                        ->default(DocumentStatus::Draft->value)
                        ->inline()
                        ->required()
                        ->live()
                        ->columnSpanFull(),

                    SilentNotice::boxInForm('publish')
                        ->visible(static fn (Get $get, ?TransparencyDocumentModel $record): bool => self::isPublished($get('status')) && ! self::isPublished($record?->status)),
                ]),

            Section::make(self::text('sections.file'))
                ->schema([
                    // Shown, never sent: what the archive keeps now
                    TextEntry::make('current_file')
                        ->label(self::text('fields.current_file'))
                        ->state(static fn (?TransparencyDocumentModel $record): string => $record instanceof TransparencyDocumentModel ? self::fileSummary($record) : '')
                        ->visibleOn('edit'),

                    FileUpload::make('file')
                        // The file the assembly approved stays: the service refuses a new one too
                        ->disabled(static fn (?TransparencyDocumentModel $record): bool => self::isApproved($record))
                        ->label(static fn (string $operation): string => self::text($operation === 'edit' ? 'fields.replacement_file' : 'fields.file'))
                        ->helperText(static fn (string $operation, ?TransparencyDocumentModel $record): string => self::isApproved($record)
                            ? self::text('approval.file_locked')
                            : self::text($operation === 'edit' ? 'helpers.replacement_file' : 'helpers.file', [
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
                    ->color(static fn (DocumentStatus $state): string => $state->colour()),

                TextColumn::make('document_date')
                    ->label(self::text('columns.document_date'))
                    ->date('d/m/Y')
                    ->sortable()
                    ->visibleFrom('sm'),

                TextColumn::make('type')
                    ->label(self::text('fields.type'))
                    ->formatStateUsing(static fn (string $state): string => app(DocumentTypesInterface::class)->of($state)->name)
                    ->wrap()
                    ->visibleFrom('md'),

                TextColumn::make('fiscal_year')
                    ->label(self::text('fields.fiscal_year'))
                    ->placeholder('—')
                    ->sortable()
                    ->alignCenter()
                    ->visibleFrom('xl'),

                TextColumn::make('approval')
                    ->label(self::text('approval.column'))
                    ->state(static fn (TransparencyDocumentModel $record): ?string => self::approvalLabel($record))
                    ->badge()
                    ->color(static fn (TransparencyDocumentModel $record): string => $record->approval()?->colour() ?? 'gray')
                    ->placeholder('—')
                    ->visibleFrom('2xl'),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(self::text('fields.type'))
                    ->options(static fn (): array => self::namesOf(app(DocumentTypesInterface::class)->all()))
                    ->searchable(static fn (): bool => count(app(DocumentTypesInterface::class)->all()) > self::TYPES_WITHOUT_SEARCH)
                    ->query(self::filterByType(...)),

                SelectFilter::make('fiscal_year')
                    ->label(self::text('fields.fiscal_year'))
                    ->options(static fn (): array => self::fiscalYearOptions()),

                SelectFilter::make('status')
                    ->label(self::text('fields.status'))
                    ->options(DocumentStatus::options()),

                SelectFilter::make('approval')
                    ->label(self::text('approval.column'))
                    ->options(MinutesApproval::options())
                    ->query(self::filterByApproval(...)),
            ])
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    self::downloadAction(),
                    self::approveAction(),
                    self::withdrawApprovalAction(),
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
            ->modalDescription(static function (Model $record): string {
                $grants = GrantModel::query()->where('resolution_document_id', $record->getKey())->count();
                $approved = $record instanceof TransparencyDocumentModel && $record->approval() === MinutesApproval::Approved;

                // Each warning adds to the others
                return self::text('delete.description')
                    .($approved ? ' '.self::text('delete.approved_minutes', ['date' => $record->approved_on?->format('d/m/Y') ?? '']) : '')
                    .($grants > 0 ? ' '.trans_choice('transparency::messages.documents.delete.used_by_grants', $grants, ['count' => $grants]) : '');
            })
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

    /**
     * The other documents include any of an unknown type, as the portal does
     *
     * @param  Builder<TransparencyDocumentModel>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<TransparencyDocumentModel>
     */
    public static function filterByType(Builder $query, array $data): Builder
    {
        $key = $data['value'] ?? null;

        if (! is_string($key) || $key === '') {
            return $query;
        }

        if ($key !== DocumentType::Other->value) {
            return $query->where('type', $key);
        }

        return $query->whereNotIn('type', array_values(array_diff(array_column(app(DocumentTypesInterface::class)->all(), 'key'), [$key])));
    }

    /**
     * @param  Builder<TransparencyDocumentModel>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<TransparencyDocumentModel>
     */
    public static function filterByApproval(Builder $query, array $data): Builder
    {
        return match ($data['value'] ?? null) {
            MinutesApproval::Pending->value => $query->where('type', DocumentType::Minutes->value)->whereNull('approved_on'),
            MinutesApproval::Approved->value => $query->where('type', DocumentType::Minutes->value)->whereNotNull('approved_on'),
            default => $query,
        };
    }

    /**
     * «Aprobar»: pending minutes only, with the day (today or earlier) and, optionally, the
     * assembly that approved them. The modal is the confirmation.
     */
    public static function approveAction(): Action
    {
        return Action::make(self::APPROVE_ACTION)
            ->label(self::text('approval.approve.label'))
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->visible(static fn (TransparencyDocumentModel $record): bool => $record->approval() === MinutesApproval::Pending)
            ->authorize(static fn (TransparencyDocumentModel $record): bool => self::canEdit($record))
            ->modalHeading(self::text('approval.approve.heading'))
            ->modalDescription(self::text('approval.approve.description'))
            ->modalSubmitActionLabel(self::text('approval.approve.submit'))
            ->schema([
                // The file looked at when approving: one replaced meanwhile is not approved unseen
                Hidden::make('seen_file_path')
                    ->default(static fn (TransparencyDocumentModel $record): string => $record->file_path),

                DatePicker::make('approved_on')
                    ->label(self::text('approval.fields.approved_on'))
                    ->helperText(self::text('approval.helpers.approved_on'))
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->default(static fn (): string => self::today())
                    ->minDate(static fn (TransparencyDocumentModel $record): string => $record->document_date->format('Y-m-d'))
                    ->maxDate(static fn (): string => self::today())
                    ->required(),

                Select::make('approving_assembly_id')
                    ->label(self::text('approval.fields.approving_assembly'))
                    ->helperText(self::text('approval.helpers.approving_assembly'))
                    ->options(static fn (): array => self::heldAssemblyOptions())
                    ->in(static fn (): array => array_keys(self::heldAssemblyOptions()))
                    ->native(false)
                    ->searchable()
                    ->nullable(),
            ])
            ->successNotificationTitle(self::text('approval.approve.done'))
            ->action(static function (TransparencyDocumentModel $record, array $data, Action $action): void {
                $day = $data['approved_on'] ?? null;
                $assembly = $data['approving_assembly_id'] ?? null;
                $seen = $data['seen_file_path'] ?? null;

                self::changeApproval($record, $action, static fn (DocumentServiceInterface $documents) => $documents->approve(
                    $record->id,
                    is_string($day) ? substr($day, 0, 10) : '',
                    is_string($assembly) && $assembly !== '' ? $assembly : null,
                    // Always compared: a missing value never approves a file nobody looked at
                    is_string($seen) ? $seen : '',
                ));
            });
    }

    /**
     * «Quitar aprobación»: back to pending, with a dialog and a box to tick
     */
    public static function withdrawApprovalAction(): Action
    {
        return Action::make(self::WITHDRAW_APPROVAL_ACTION)
            ->label(self::text('approval.withdraw.label'))
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('danger')
            ->visible(static fn (TransparencyDocumentModel $record): bool => $record->approval() === MinutesApproval::Approved)
            ->authorize(static fn (TransparencyDocumentModel $record): bool => self::canEdit($record))
            ->modalHeading(self::text('approval.withdraw.heading'))
            ->modalDescription(self::text('approval.withdraw.description'))
            ->modalSubmitActionLabel(self::text('approval.withdraw.submit'))
            ->schema([
                Checkbox::make('confirmation')
                    ->label(self::text('approval.withdraw.confirmation'))
                    ->accepted()
                    ->required(),
            ])
            ->successNotificationTitle(self::text('approval.withdraw.done'))
            ->action(static function (TransparencyDocumentModel $record, Action $action): void {
                self::changeApproval($record, $action, static fn (DocumentServiceInterface $documents) => $documents->withdrawApproval($record->id));
            });
    }

    /**
     * The assemblies minutes can name, newest first: every one but the cancelled; the one already
     * held is kept, so the form still saves when it was cancelled since.
     *
     * @return array<string, string>
     */
    public static function assemblyOptions(?string $current = null): array
    {
        $assemblies = AssemblyModel::query()
            ->where(static function (Builder $query) use ($current): void {
                $query->where('status', '!=', AssemblyStatus::Cancelled->value);

                if ($current !== null) {
                    $query->orWhereKey($current);
                }
            })
            ->orderByDesc('held_at')
            ->get();

        $options = [];

        foreach ($assemblies as $assembly) {
            $options[$assembly->id] = AssemblyResource::title($assembly);
        }

        return $options;
    }

    /**
     * The assemblies that may have approved minutes: those already held, newest first
     *
     * @return array<string, string>
     */
    public static function heldAssemblyOptions(): array
    {
        $options = [];

        foreach (AssemblyModel::query()->where('status', AssemblyStatus::Held->value)->orderByDesc('held_at')->get() as $assembly) {
            $options[$assembly->id] = AssemblyResource::title($assembly);
        }

        return $options;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTransparencyDocuments::route('/'),
            'create' => CreateTransparencyDocument::route('/create'),
            'edit' => EditTransparencyDocument::route('/{record}/edit'),
        ];
    }

    /**
     * @param  callable(DocumentServiceInterface): void  $change
     */
    private static function changeApproval(TransparencyDocumentModel $record, Action $action, callable $change): void
    {
        try {
            $change(app(DocumentServiceInterface::class));
        } catch (DocumentRefusedException $exception) {
            $action->failureNotificationTitle($exception->reason->message());
            $action->failure();
            $record->refresh();

            return;
        } catch (DocumentNotFoundException) {
            $action->failureNotificationTitle(self::text('validation.gone'));
            $action->failure();

            return;
        }

        $record->refresh();
        $action->success();
    }

    private static function isApproved(?TransparencyDocumentModel $record): bool
    {
        return $record?->approval() === MinutesApproval::Approved;
    }

    private static function isPublished(mixed $status): bool
    {
        return $status === DocumentStatus::Published || $status === DocumentStatus::Published->value;
    }

    private static function isMinutes(mixed $type): bool
    {
        return $type === DocumentType::Minutes->value;
    }

    /** «Pendiente de aprobación», «Aprobada el 01/04/2027»; null for other documents */
    private static function approvalLabel(TransparencyDocumentModel $record): ?string
    {
        return match ($record->approval()) {
            MinutesApproval::Pending => MinutesApproval::Pending->label(),
            MinutesApproval::Approved => self::text('approval.approved_on', ['date' => $record->approved_on?->format('d/m/Y') ?? '']),
            null => null,
        };
    }

    private static function approvalSummary(TransparencyDocumentModel $record): string
    {
        if ($record->approval() !== MinutesApproval::Approved) {
            return self::text('approval.summary_pending');
        }

        $date = $record->approved_on?->format('d/m/Y') ?? '';
        $assembly = $record->approvingAssembly;

        return $assembly instanceof AssemblyModel
            ? self::text('approval.summary_approved_by', ['date' => $date, 'assembly' => mb_lcfirst(AssemblyResource::title($assembly))])
            : self::text('approval.summary_approved', ['date' => $date]);
    }

    /** Today in the display zone, `Y-m-d` */
    private static function today(): string
    {
        return app(TimezoneServiceInterface::class)->today()->format('Y-m-d');
    }

    /** «PDF · 1,2 MB» */
    public static function fileSummary(TransparencyDocumentModel $record): string
    {
        return $record->file_kind->label().' · '.FileSize::format($record->file_bytes);
    }

    private static function needsFiscalYear(mixed $type): bool
    {
        return is_string($type) && app(DocumentTypesInterface::class)->find($type)?->byFiscalYear === true;
    }

    /**
     * @return array<string, string>
     */
    private static function typeOptions(?TransparencyDocumentModel $record): array
    {
        return self::namesOf(app(DocumentTypesInterface::class)->offered($record?->type));
    }

    /**
     * @param  list<DocumentTypeDTO>  $types
     * @return array<string, string>
     */
    private static function namesOf(array $types): array
    {
        return array_column($types, 'name', 'key');
    }

    /** What the chosen type is for; nothing until one is chosen */
    private static function aboutType(mixed $key): ?string
    {
        return is_string($key) ? app(DocumentTypesInterface::class)->find($key)?->about() : null;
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
