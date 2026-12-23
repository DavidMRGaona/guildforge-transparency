<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources;

use App\Filament\Actions\RowDetailsAction;
use App\Filament\Resources\BaseResource;
use App\Filament\Support\PanelNavigationGroup;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Transparency\Application\DTOs\DocumentTypeDataDTO;
use Modules\Transparency\Application\DTOs\DocumentTypeDTO;
use Modules\Transparency\Application\Services\DocumentTypeServiceInterface;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Domain\DocumentTypeRules;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Exceptions\DocumentTypeRefusedException;
use Modules\Transparency\Filament\Concerns\CapitalisesListHeading;
use Modules\Transparency\Filament\Resources\DocumentTypeResource\Pages\ListDocumentTypes;
use Modules\Transparency\Filament\Support\VisibleTextRule;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentTypeModel;

/**
 * «Asociación → Transparencia → Tipos de documento»: the platform's types and the association's own,
 * written with `transparency.manage` (DocumentTypePolicy) through DocumentTypeServiceInterface. The
 * list is the one DocumentTypesInterface gives, not a query: a type of the platform's nobody changed
 * has no row. That is also why a type is written in a dialog and has no page of its own.
 */
final class DocumentTypeResource extends BaseResource
{
    use CapitalisesListHeading;

    protected static ?string $model = DocumentTypeModel::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    // The last of the children of «Transparencia»: rules 10, board 20, assemblies 30, grants 40,
    // requests 50, proposals 60
    protected static ?int $navigationSort = 70;

    protected static ?string $slug = 'tipos-de-documento';

    protected static ?string $recordTitleAttribute = 'name';

    public const string STOP_USING_ACTION = 'stopUsing';

    public const string USE_AGAIN_ACTION = 'useAgain';

    public const string RESTORE_NAMES_ACTION = 'restoreNames';

    /** Values of the field that says how the documents of a type are sorted */
    public const string BY_DATE = 'date';

    public const string BY_FISCAL_YEAR = 'fiscal_year';

    public static function getNavigationGroup(): string
    {
        return PanelNavigationGroup::Association->getLabel();
    }

    /**
     * The exact label of the «Transparencia» entry (the documents resource), so both always agree:
     * a child whose parent label matches nothing does not show.
     */
    public static function getNavigationParentItem(): string
    {
        return TransparencyDocumentResource::getNavigationLabel();
    }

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

    public static function getRecordTitle(?Model $record): string
    {
        return $record instanceof DocumentTypeModel ? self::typeOf($record)->name : self::getModelLabel();
    }

    /**
     * Over the types there are, not over the rows: the ones without a row are found too.
     *
     * @return Collection<int, GlobalSearchResult>
     */
    public static function getGlobalSearchResults(string $search): Collection
    {
        $results = [];

        foreach (array_slice(self::records($search), 0, self::getGlobalSearchResultsLimit()) as $record) {
            $url = self::getGlobalSearchResultUrl($record);

            if ($url !== null) {
                $results[] = new GlobalSearchResult(
                    title: self::getRecordTitle($record),
                    url: $url,
                    details: [self::text('fields.group_name') => self::typeOf($record)->groupName],
                );
            }
        }

        return new Collection($results);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')
                ->label(self::text('fields.name'))
                ->helperText(self::text('helpers.name'))
                ->required()
                ->maxLength(DocumentTypeRules::NAME_MAX_LENGTH)
                ->rules([new VisibleTextRule, self::freeNameRule(...)]),

            TextInput::make('group_name')
                ->label(self::text('fields.group_name'))
                ->helperText(self::text('helpers.group_name'))
                ->required()
                ->maxLength(DocumentTypeRules::NAME_MAX_LENGTH)
                ->rules([new VisibleTextRule, self::freeGroupNameRule(...)]),

            ToggleButtons::make('sorting')
                ->label(self::text('fields.sorting'))
                ->helperText(static fn (?DocumentTypeModel $record): string => self::text(match (true) {
                    ! self::sortingIsLocked($record) => 'helpers.sorting',
                    self::isOfThePlatform($record) => 'helpers.sorting_of_the_platform',
                    default => 'helpers.sorting_locked',
                }))
                ->options([self::BY_DATE => self::text('sorting.date'), self::BY_FISCAL_YEAR => self::text('sorting.fiscal_year')])
                ->default(self::BY_DATE)
                ->disabled(self::sortingIsLocked(...))
                ->inline()
                ->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->records(static fn (?string $search): array => self::records($search))
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->label(self::text('fields.name'))
                    ->state(static fn (DocumentTypeModel $record): string => self::typeOf($record)->name)
                    ->description(static fn (DocumentTypeModel $record): ?string => self::behaviourOf($record))
                    ->searchable()
                    ->wrap(),

                TextColumn::make('group_name')
                    ->label(self::text('fields.group_name'))
                    ->state(static fn (DocumentTypeModel $record): string => self::typeOf($record)->groupName)
                    ->wrap()
                    ->visibleFrom('xl'),

                TextColumn::make('sorting')
                    ->label(self::text('columns.sorting'))
                    ->state(static fn (DocumentTypeModel $record): string => self::text('sorting.'.(self::typeOf($record)->byFiscalYear ? self::BY_FISCAL_YEAR : self::BY_DATE)))
                    ->visibleFrom('2xl'),

                TextColumn::make('documents')
                    ->label(self::text('columns.documents'))
                    ->state(static fn (DocumentTypeModel $record): int => self::documentsOf($record))
                    ->alignCenter()
                    ->visibleFrom('sm'),

                TextColumn::make('in_use')
                    ->label(self::text('columns.in_use'))
                    ->state(static fn (DocumentTypeModel $record): string => self::text(self::typeOf($record)->inUse ? 'in_use.yes' : 'in_use.no'))
                    ->badge()
                    ->color(static fn (DocumentTypeModel $record): string => self::typeOf($record)->inUse ? 'success' : 'gray'),
            ])
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    self::editAction(),
                    self::restoreNamesAction(),
                    self::stopUsingAction(),
                    self::useAgainAction(),
                    self::deleteAction(),
                ]),
            ])
            // Only the whole list: dragging a searched one would order just the rows shown
            ->reorderable('position', static fn (ListDocumentTypes $livewire): bool => ! $livewire->hasTableSearch());
    }

    public static function createAction(): CreateAction
    {
        return CreateAction::make()
            ->modalHeading(self::text('create'))
            ->modalWidth(Width::Large)
            ->createAnother(false)
            ->disabled(static fn (): bool => self::listIsFull())
            ->tooltip(static fn (): ?string => self::listIsFull() ? self::text('full', ['max' => DocumentTypeRules::MAX_TYPES]) : null)
            ->using(static function (array $data, CreateAction $action): Model {
                $key = '';
                self::change($action, static function (DocumentTypeServiceInterface $types) use ($data, &$key): void {
                    $key = $types->create(self::toDto($data));
                });

                return DocumentTypeModel::query()->findOrFail($key);
            });
    }

    public static function editAction(): EditAction
    {
        return EditAction::make()
            ->modalWidth(Width::Large)
            ->modalDescription(static fn (DocumentTypeModel $record): ?string => self::isOfThePlatform($record)
                ? self::text('of_the_platform', ['behaviour' => (string) self::typeOf($record)->platform?->behaviour()])
                : null)
            ->fillForm(static function (DocumentTypeModel $record): array {
                $type = self::typeOf($record);

                return [
                    'name' => $type->name,
                    'group_name' => $type->groupName,
                    'sorting' => $type->byFiscalYear ? self::BY_FISCAL_YEAR : self::BY_DATE,
                ];
            })
            ->using(static function (DocumentTypeModel $record, array $data, EditAction $action): void {
                // Locked, the field sends nothing: it stays as it is
                $data['sorting'] ??= self::typeOf($record)->byFiscalYear ? self::BY_FISCAL_YEAR : self::BY_DATE;
                self::change($action, static fn (DocumentTypeServiceInterface $types) => $types->update($record->key, self::toDto($data)));
            });
    }

    /** «Volver al nombre original», of one of the platform's under another name */
    public static function restoreNamesAction(): Action
    {
        return Action::make(self::RESTORE_NAMES_ACTION)
            ->label(self::text('restore.label'))
            ->icon('heroicon-o-arrow-uturn-left')
            ->visible(static fn (DocumentTypeModel $record): bool => self::typeOf($record)->renamed)
            ->authorize(static fn (DocumentTypeModel $record): bool => self::canEdit($record))
            ->requiresConfirmation()
            ->modalDescription(static fn (DocumentTypeModel $record): string => self::text('restore.description', [
                'name' => (string) self::typeOf($record)->platform?->originalName(),
                'group' => (string) self::typeOf($record)->platform?->originalGroupName(),
            ]))
            ->modalSubmitActionLabel(self::text('restore.submit'))
            ->successNotificationTitle(self::text('restore.done'))
            ->action(static function (DocumentTypeModel $record, Action $action): void {
                self::change($action, static fn (DocumentTypeServiceInterface $types) => $types->restoreNames($record->key));
                $action->success();
            });
    }

    /** «Dejar de usar»: every type but «Otro documento» */
    public static function stopUsingAction(): Action
    {
        return Action::make(self::STOP_USING_ACTION)
            ->label(self::text('stop_using.label'))
            ->icon('heroicon-o-eye-slash')
            ->visible(static fn (DocumentTypeModel $record): bool => self::canStopBeingUsed($record))
            ->authorize(static fn (DocumentTypeModel $record): bool => self::canEdit($record))
            ->requiresConfirmation()
            ->modalHeading(static fn (DocumentTypeModel $record): string => self::text('stop_using.heading', ['name' => self::typeOf($record)->name]))
            ->modalDescription(self::text('stop_using.description'))
            ->modalSubmitActionLabel(self::text('stop_using.label'))
            ->successNotificationTitle(self::text('stop_using.done'))
            ->action(static function (DocumentTypeModel $record, Action $action): void {
                self::change($action, static fn (DocumentTypeServiceInterface $types) => $types->stopUsing($record->key));
                $action->success();
            });
    }

    public static function useAgainAction(): Action
    {
        return Action::make(self::USE_AGAIN_ACTION)
            ->label(self::text('use_again.label'))
            ->icon('heroicon-o-eye')
            ->visible(static fn (DocumentTypeModel $record): bool => ! self::typeOf($record)->inUse)
            ->authorize(static fn (DocumentTypeModel $record): bool => self::canEdit($record))
            ->successNotificationTitle(self::text('use_again.done'))
            ->action(static function (DocumentTypeModel $record, Action $action): void {
                self::change($action, static fn (DocumentTypeServiceInterface $types) => $types->useAgain($record->key));
                $action->success();
            });
    }

    /**
     * An own type without documents, with a dialog and a box to tick. With documents the dialog says
     * how many and offers to stop using it instead.
     */
    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->modalDescription(static fn (DocumentTypeModel $record): string => trans_choice(
                'transparency::messages.document_types.delete.'.(self::canStopBeingUsed($record) ? 'description' : 'description_not_used'),
                self::documentsOf($record),
                ['count' => self::documentsOf($record)],
            ))
            ->schema(static fn (DocumentTypeModel $record): array => self::documentsOf($record) > 0 ? [] : [
                Checkbox::make('confirmation')
                    ->label(self::text('delete.confirmation'))
                    ->accepted()
                    ->required(),
            ])
            ->modalSubmitAction(static fn (Action $action, DocumentTypeModel $record): Action|false => self::documentsOf($record) > 0 ? false : $action)
            ->extraModalFooterActions([
                self::stopUsingAction()
                    ->visible(static fn (DocumentTypeModel $record): bool => self::canStopBeingUsed($record) && self::documentsOf($record) > 0)
                    // The dialog it is in has said it already
                    ->modalHidden()
                    ->cancelParentActions(),
            ])
            ->using(static function (DocumentTypeModel $record, DeleteAction $action): bool {
                self::change($action, static fn (DocumentTypeServiceInterface $types) => $types->delete($record->key));

                return true;
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListDocumentTypes::route('/')];
    }

    /**
     * Every type in its order, as Filament's rows: only its key and how many documents it has, never
     * to be saved. What else they show is read from DocumentTypesInterface.
     *
     * @return list<DocumentTypeModel>
     */
    private static function records(?string $search): array
    {
        $words = array_filter(explode(' ', self::comparable($search ?? '')), static fn (string $word): bool => $word !== '');
        $documents = app(DocumentTypeServiceInterface::class)->documentCounts();
        $records = [];

        foreach (app(DocumentTypesInterface::class)->all() as $type) {
            $text = self::comparable($type->name.' '.$type->groupName);

            if (array_all($words, static fn (string $word): bool => str_contains($text, $word))) {
                $record = new DocumentTypeModel(['key' => $type->key]);
                $record->documents = $documents[$type->key];
                $records[] = $record;
            }
        }

        return $records;
    }

    private static function comparable(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }

    private static function typeOf(DocumentTypeModel $record): DocumentTypeDTO
    {
        return app(DocumentTypesInterface::class)->of($record->key);
    }

    /** What sets a type apart, said under its name */
    private static function behaviourOf(DocumentTypeModel $record): ?string
    {
        $type = self::typeOf($record);

        return $type->platform?->behaviour() ?? ($type->byFiscalYear ? self::text('behaviours.own_by_fiscal_year') : null);
    }

    private static function documentsOf(DocumentTypeModel $record): int
    {
        return $record->documents;
    }

    private static function isOfThePlatform(?DocumentTypeModel $record): bool
    {
        return $record instanceof DocumentTypeModel && self::typeOf($record)->platform instanceof DocumentType;
    }

    private static function canStopBeingUsed(DocumentTypeModel $record): bool
    {
        $type = self::typeOf($record);

        return $type->inUse && ! $type->is(DocumentType::Other);
    }

    private static function sortingIsLocked(?DocumentTypeModel $record): bool
    {
        return $record instanceof DocumentTypeModel && (self::isOfThePlatform($record) || self::documentsOf($record) > 0);
    }

    private static function listIsFull(): bool
    {
        return count(app(DocumentTypesInterface::class)->all()) >= DocumentTypeRules::MAX_TYPES;
    }

    /** What the service would refuse, said on the field */
    private static function freeNameRule(?DocumentTypeModel $record): Closure
    {
        return self::freeRule($record, static fn (DocumentTypeDTO $type): string => $type->name, 'refusals.name_taken');
    }

    private static function freeGroupNameRule(?DocumentTypeModel $record): Closure
    {
        return self::freeRule($record, static fn (DocumentTypeDTO $type): string => $type->groupName, 'refusals.group_name_taken');
    }

    /**
     * @param  Closure(DocumentTypeDTO): string  $nameOf
     */
    private static function freeRule(?DocumentTypeModel $record, Closure $nameOf, string $message): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($record, $nameOf, $message): void {
            $written = DocumentTypeRules::comparable(is_string($value) ? trim($value) : '');

            foreach (app(DocumentTypesInterface::class)->all() as $type) {
                if ($type->key !== $record?->key && DocumentTypeRules::comparable($nameOf($type)) === $written) {
                    $fail(self::text($message));

                    return;
                }
            }
        };
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException a forged call only: the form asks for both names
     */
    private static function toDto(array $data): DocumentTypeDataDTO
    {
        $name = $data['name'] ?? null;
        $groupName = $data['group_name'] ?? null;

        return DocumentTypeDataDTO::fromInput(
            is_string($name) ? $name : null,
            is_string($groupName) ? $groupName : null,
            ($data['sorting'] ?? null) === self::BY_FISCAL_YEAR,
        );
    }

    /**
     * What the service refuses is said in a notification and leaves the dialog as it was: somebody
     * else changed the types meanwhile. Either way the list is worked out again: finding the row of
     * the action filled it with the types there were.
     *
     * @param  Closure(DocumentTypeServiceInterface): void  $change
     */
    private static function change(Action $action, Closure $change): void
    {
        try {
            $change(app(DocumentTypeServiceInterface::class));
        } catch (DocumentTypeRefusedException $exception) {
            $action->failureNotificationTitle($exception->userMessage());
            // Halting leaves the dialog open and sends nothing by itself
            $action->sendFailureNotification();
            $action->halt();
        } finally {
            $list = $action->getLivewire();

            if ($list instanceof ListDocumentTypes) {
                $list->flushCachedTableRecords();
            }
        }
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private static function text(string $key, array $replace = []): string
    {
        return (string) __('transparency::messages.document_types.'.$key, $replace);
    }
}
