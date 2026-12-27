<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources;

use App\Application\Services\TimezoneServiceInterface;
use App\Filament\Actions\RowDetailsAction;
use App\Filament\Resources\BaseResource;
use App\Filament\Support\PanelNavigationGroup;
use Closure;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\PortalAudience;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\ValueObjects\BoardEntryRules;
use Modules\Transparency\Filament\Concerns\CapitalisesListHeading;
use Modules\Transparency\Filament\Resources\BoardMemberResource\Pages\CreateBoardMember;
use Modules\Transparency\Filament\Resources\BoardMemberResource\Pages\EditBoardMember;
use Modules\Transparency\Filament\Resources\BoardMemberResource\Pages\ListBoardMembers;
use Modules\Transparency\Filament\Support\BoardAccountOptions;
use Modules\Transparency\Filament\Support\PendingNameErasure;
use Modules\Transparency\Filament\Support\VisibleTextRule;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;

/**
 * «Asociación → Transparencia → Junta directiva»: the whole history of the board, written with
 * `transparency.manage` (BoardMemberPolicy). The portal shows only the positions in force today.
 * Each entry keeps the name written here: linking an account only lets the portal point to its
 * profile, when the person looking may see it.
 */
final class BoardMemberResource extends BaseResource
{
    use CapitalisesListHeading;

    protected static ?string $model = BoardMemberModel::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    // Under «Transparencia» (group «Asociación», slot 30); among its siblings: rules 10, board 20,
    // assemblies 30, grants 40, requests 50
    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'junta-directiva';

    protected static ?string $recordTitleAttribute = 'display_name';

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

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['position', 'display_name'];
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return $record instanceof BoardMemberModel ? [self::text('fields.position') => $record->position] : [];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    TextInput::make('position')
                        ->label(self::text('fields.position'))
                        ->helperText(self::text('helpers.position'))
                        ->required()
                        ->maxLength(BoardEntryRules::POSITION_MAX)
                        ->rules([new VisibleTextRule(plainLine: true)])
                        ->dehydrateStateUsing(static fn (mixed $state): mixed => is_string($state) ? trim($state) : $state),

                    TextInput::make('display_name')
                        ->label(self::text('fields.display_name'))
                        ->helperText(static fn (?Model $record, Get $get): string => match (true) {
                            self::nameWasErased($record) => __('transparency::personal_data.board.erased.name'),
                            PendingNameErasure::staysAfterSaving($record, $get) => PendingNameErasure::explanation($get('ends_on')),
                            app(PortalSettingsInterface::class)->audienceOf(PortalBlock::Board) === PortalAudience::Public => self::text('helpers.display_name_public'),
                            default => self::text('helpers.display_name'),
                        })
                        // Asked of the stored record on every request: a name erased while the form
                        // was open is not written back. A disabled field is still validated
                        ->disabled(self::nameWasErased(...))
                        ->placeholder(static fn (?Model $record): ?string => $record instanceof BoardMemberModel && $record->display_name === null ? $record->shownName() : null)
                        ->required(static fn (?Model $record): bool => ! self::nameWasErased($record))
                        ->maxLength(BoardEntryRules::NAME_MAX)
                        ->rules([new VisibleTextRule(plainLine: true)])
                        ->dehydrateStateUsing(static fn (mixed $state): mixed => is_string($state) ? trim($state) : $state),

                    Checkbox::make(PendingNameErasure::SOMEBODY_ELSES)
                        ->label(__('transparency::personal_data.board.somebody_elses.label'))
                        ->helperText(__('transparency::personal_data.board.somebody_elses.helper'))
                        ->visible(PendingNameErasure::isStoredFor(...))
                        ->live()
                        ->rules([self::anotherNameRule(...)])
                        ->columnSpanFull(),

                    Select::make('user_id')
                        ->label(self::text('fields.account'))
                        ->helperText(static fn (?Model $record): string => self::nameWasErased($record)
                            ? __('transparency::personal_data.board.erased.account')
                            : self::text('helpers.account'))
                        // An account would give its profile to a name that is no longer there
                        ->disabled(self::nameWasErased(...))
                        ->live()
                        ->searchable()
                        ->native(false)
                        ->dehydrateStateUsing(static fn (mixed $state): mixed => is_string($state) && $state !== '' ? Str::lower($state) : $state)
                        ->getSearchResultsUsing(static fn (string $search): array => (new BoardAccountOptions)->search($search))
                        ->getOptionLabelUsing(static fn (mixed $value): string => (new BoardAccountOptions)->label($value) ?? self::text('account_unavailable'))
                        ->rules([self::accountRule(...)]),

                    DatePicker::make('starts_on')
                        ->label(self::text('fields.starts_on'))
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->required(),

                    DatePicker::make('ends_on')
                        ->label(self::text('fields.ends_on'))
                        ->helperText(static fn (?Model $record, Get $get): string => PendingNameErasure::staysAfterSaving($record, $get) && ! PendingNameErasure::isPeriodOff()
                            ? self::text('helpers.ends_on').' '.__('transparency::personal_data.board.pending.decides')
                            : self::text('helpers.ends_on'))
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->live()
                        ->afterOrEqual('starts_on'),

                    // Shown while the date is being written, and asked again by the server on saving
                    Checkbox::make(PendingNameErasure::ERASE_NOW)
                        ->label(__('transparency::personal_data.board.erase_now.label'))
                        ->helperText(__('transparency::personal_data.board.erase_now.helper'))
                        ->visible(static fn (?Model $record, Get $get): bool => PendingNameErasure::staysAfterSaving($record, $get)
                            && PendingNameErasure::isDueNextSweep($get('ends_on')))
                        ->accepted()
                        ->dehydrated(false)
                        ->columnSpanFull(),

                    TextInput::make('sort')
                        ->label(self::text('fields.sort'))
                        ->helperText(self::text('helpers.sort'))
                        ->numeric()
                        ->integer()
                        ->minValue(0)
                        ->maxValue(65535)
                        ->default(0)
                        ->required(),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('position')
                    ->label(self::text('fields.position'))
                    ->searchable()
                    ->sortable()
                    ->wrap(),

                TextColumn::make('display_name')
                    ->label(self::text('columns.display_name'))
                    ->placeholder(__('transparency::personal_data.board.erased_name'))
                    ->description(PendingNameErasure::columnNote(...))
                    ->searchable()
                    ->wrap(),

                TextColumn::make('starts_on')
                    ->label(self::text('fields.starts_on'))
                    ->date('d/m/Y')
                    ->sortable()
                    ->visibleFrom('sm'),

                TextColumn::make('ends_on')
                    ->label(self::text('fields.ends_on'))
                    ->date('d/m/Y')
                    ->placeholder(self::text('in_force'))
                    ->sortable()
                    ->visibleFrom('md'),

                TextColumn::make('account')
                    ->label(self::text('fields.account'))
                    ->state(static fn (BoardMemberModel $record): string => $record->user_id === null ? self::text('not_linked') : self::text('linked'))
                    ->visibleFrom('xl'),
            ])
            ->filters([
                SelectFilter::make('state')
                    ->label(self::text('filters.state'))
                    ->options([
                        'current' => self::text('filters.current'),
                        'past' => self::text('filters.past'),
                        'upcoming' => self::text('filters.upcoming'),
                    ])
                    ->query(self::filterByState(...)),
            ])
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    EditAction::make(),
                    self::deleteAction(DeleteAction::make()),
                ]),
            ])
            // Board order first; within it the latest start first, so the history reads well
            ->defaultSort(static fn (Builder $query): Builder => $query->orderBy('sort')->orderByDesc('starts_on'));
    }

    /**
     * @param  Builder<BoardMemberModel>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<BoardMemberModel>
     */
    public static function filterByState(Builder $query, array $data): Builder
    {
        $today = app(TimezoneServiceInterface::class)->today()->format('Y-m-d');

        return match ($data['value'] ?? null) {
            'current' => $query->inForceOn($today),
            'past' => $query->endedBefore($today),
            'upcoming' => $query->startingAfter($today),
            default => $query,
        };
    }

    /**
     * Deleting a position loses part of the association's history: a dialog with a box to tick
     */
    public static function deleteAction(DeleteAction $action): DeleteAction
    {
        return $action
            ->modalDescription(self::text('delete_description'))
            ->schema([
                Checkbox::make('confirmation')
                    ->label(self::text('delete_confirmation'))
                    ->accepted()
                    ->required(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBoardMembers::route('/'),
            'create' => CreateBoardMember::route('/create'),
            'edit' => EditBoardMember::route('/{record}/edit'),
        ];
    }

    /**
     * The selector only offers some accounts, and a request can name any: an account is accepted
     * when it is offered, or when it is the one the entry already holds (so an entry whose account
     * was deactivated since can still be edited).
     */
    private static function accountRule(?Model $record): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            if ($value === null || $value === '') {
                return;
            }

            if ($record instanceof BoardMemberModel && is_string($value) && $record->user_id === Str::lower($value)) {
                return;
            }

            if (! (new BoardAccountOptions)->isOffered($value)) {
                $fail(self::text('validation.account'));
            }
        };
    }

    /**
     * The box is about the name being written: ticked over the same one, it would only take the
     * erasure back
     */
    private static function anotherNameRule(?Model $record, Get $get): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($record, $get): void {
            $name = $get('display_name');

            if ((bool) $value && $record instanceof BoardMemberModel && is_string($name) && trim($name) === $record->display_name) {
                $fail(__('transparency::personal_data.board.somebody_elses.same_name'));
            }
        };
    }

    private static function nameWasErased(?Model $record): bool
    {
        return $record instanceof BoardMemberModel && $record->display_name === null;
    }

    private static function text(string $key): string
    {
        return (string) __('transparency::messages.board.'.$key);
    }
}
