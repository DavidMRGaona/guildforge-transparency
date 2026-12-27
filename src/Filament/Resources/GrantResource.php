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
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\GrantRules;
use Modules\Transparency\Domain\ValueObjects\Euros;
use Modules\Transparency\Filament\Concerns\CapitalisesListHeading;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\CreateGrant;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\EditGrant;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\ListGrants;
use Modules\Transparency\Filament\Support\TreasuryGrantActions;
use Modules\Transparency\Filament\Support\VisibleTextRule;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;

/**
 * «Asociación → Transparencia → Subvenciones»: public grants and aid the association received,
 * written with `transparency.manage` (GrantPolicy), or brought from the treasury, which then says
 * the amounts (TreasuryGrantActions). The others are typed in euros (comma or point,
 * two decimals at most) and stored as whole cents, read digit by digit so nothing is rounded.
 */
final class GrantResource extends BaseResource
{
    use CapitalisesListHeading;

    protected static ?string $model = GrantModel::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    // Among the children of «Transparencia» (the documents entry holds slot 30 of its group):
    // rules 10, board 20, assemblies 30, grants 40, requests 50
    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'subvenciones';

    protected static ?string $recordTitleAttribute = 'purpose';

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
        return ['grantor', 'purpose'];
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return $record instanceof GrantModel ? [self::text('fields.grantor') => $record->grantor] : [];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    ...self::wordFields(),

                    TextInput::make('awarded_cents')
                        ->label(self::text('fields.awarded'))
                        ->helperText(static fn (?GrantModel $record): string => self::text(self::followsTreasury($record) ? 'helpers.of_the_treasury' : 'helpers.amount'))
                        ->suffix('€')
                        ->inputMode('decimal')
                        ->disabled(self::followsTreasury(...))
                        ->required()
                        ->formatStateUsing(static fn (mixed $state): ?string => self::centsToText($state))
                        ->rules([self::amountRule(...), self::positiveRule(...)])
                        ->dehydrateStateUsing(static fn (mixed $state): ?int => self::textToCents($state)),

                    self::receivedField()
                        ->helperText(static fn (Get $get, ?GrantModel $record): string => self::text(match (true) {
                            ! self::followsTreasury($record) => 'helpers.received',
                            $get('received_by_hand') === true => 'helpers.received_by_hand',
                            default => 'helpers.received_of_the_treasury',
                        }))
                        ->disabled(static fn (Get $get, ?GrantModel $record): bool => self::followsTreasury($record) && $get('received_by_hand') !== true)
                        ->rules([
                            // The treasury's are told as its books have them, and nobody could mend them here
                            static fn (Get $get, ?GrantModel $record): Closure => self::notAboveAwarded(match (true) {
                                ! self::followsTreasury($record) => $get('awarded_cents'),
                                $get('received_by_hand') === true => $record?->awarded_cents,
                                default => null,
                            }, $record),
                        ]),

                    TextInput::make('returned_cents')
                        ->label(self::text('fields.returned'))
                        ->helperText(static fn (?GrantModel $record): string => self::text(self::followsTreasury($record) ? 'helpers.of_the_treasury' : 'helpers.returned'))
                        ->suffix('€')
                        ->inputMode('decimal')
                        ->disabled(self::followsTreasury(...))
                        ->formatStateUsing(static fn (mixed $state): ?string => self::centsToText($state))
                        ->rules([self::amountRule(...)])
                        ->dehydrateStateUsing(static fn (mixed $state): ?int => self::textToCents($state)),

                    self::receivedByHandField()
                        ->visible(self::followsTreasury(...))
                        ->columnSpanFull(),

                    Callout::make(self::text('treasury.received.heading'))
                        ->description(static fn (?GrantModel $record): string => (string) __('transparency::messages.grants.treasury.received.given_back', [
                            'written' => $record?->received_cents === null ? self::text('not_recorded') : self::money($record->received_cents),
                        ]))
                        ->warning()
                        ->visible(static fn (Get $get, ?GrantModel $record): bool => self::followsTreasury($record)
                            && $record?->received_by_hand === true && $get('received_by_hand') !== true)
                        ->columnSpanFull(),

                    Select::make('resolution_document_id')
                        ->label(self::text('fields.resolution'))
                        ->helperText(self::text('helpers.resolution'))
                        ->relationship('resolution', 'title')
                        ->getOptionLabelFromRecordUsing(static fn (TransparencyDocumentModel $record): string => self::documentLabel($record))
                        ->searchable()
                        ->preload()
                        ->native(false)
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    /**
     * What somebody says of a grant, whether its amounts are written here or are the treasury's
     *
     * @return list<TextInput>
     */
    public static function wordFields(): array
    {
        return [
            TextInput::make('grantor')
                ->label(self::text('fields.grantor'))
                ->helperText(self::text('helpers.grantor'))
                ->required()
                ->maxLength(GrantRules::GRANTOR_MAX_LENGTH)
                ->rules([new VisibleTextRule(plainLine: true)])
                ->dehydrateStateUsing(static fn (mixed $state): mixed => is_string($state) ? trim($state) : $state),

            TextInput::make('purpose')
                ->label(self::text('fields.purpose'))
                ->helperText(self::text('helpers.purpose'))
                ->required()
                ->maxLength(GrantRules::PURPOSE_MAX_LENGTH)
                ->rules([new VisibleTextRule(plainLine: true)])
                ->dehydrateStateUsing(static fn (mixed $state): mixed => is_string($state) ? trim($state) : $state),

            TextInput::make('year')
                ->label(self::text('fields.year'))
                ->numeric()
                ->integer()
                ->minValue(GrantRules::YEAR_MIN)
                ->maxValue(static fn (): int => self::latestYear())
                ->default(static fn (): int => (int) app(TimezoneServiceInterface::class)->today()->format('Y'))
                ->required(),
        ];
    }

    /**
     * What was received, which somebody may write though the rest is the treasury's
     */
    public static function receivedField(string $name = 'received_cents'): TextInput
    {
        return TextInput::make($name)
            ->label(self::text('fields.received'))
            ->suffix('€')
            ->inputMode('decimal')
            ->formatStateUsing(static fn (mixed $state): ?string => self::centsToText($state))
            ->rules([self::amountRule(...)])
            ->dehydrateStateUsing(static fn (mixed $state): ?int => self::textToCents($state));
    }

    public static function receivedByHandField(string $name = 'received_by_hand'): Checkbox
    {
        return Checkbox::make($name)
            ->label(self::text('fields.received_by_hand'))
            ->helperText(self::text('helpers.by_hand'))
            ->live();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('purpose')
                    ->label(self::text('fields.purpose'))
                    ->description(TreasuryGrantActions::standing(...))
                    ->searchable()
                    ->wrap(),

                TextColumn::make('grantor')
                    ->label(self::text('fields.grantor'))
                    ->searchable()
                    ->wrap()
                    ->visibleFrom('sm'),

                TextColumn::make('year')
                    ->label(self::text('fields.year'))
                    ->sortable()
                    ->alignCenter()
                    ->visibleFrom('md'),

                TextColumn::make('awarded_cents')
                    ->label(self::text('fields.awarded'))
                    ->state(static fn (GrantModel $record): string => self::money($record->awarded_cents))
                    ->sortable()
                    ->alignEnd()
                    ->visibleFrom('xl'),

                TextColumn::make('received_cents')
                    ->label(self::text('fields.received'))
                    ->state(static fn (GrantModel $record): ?string => $record->received_cents === null ? null : self::money($record->received_cents))
                    ->placeholder(self::text('not_recorded'))
                    ->sortable()
                    ->alignEnd()
                    ->visibleFrom('2xl'),
            ])
            ->filters([
                SelectFilter::make('year')
                    ->label(self::text('filters.year'))
                    ->options(static fn (): array => self::yearOptions())
                    ->native(false),
            ])
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    EditAction::make(),
                    TreasuryGrantActions::link(),
                    TreasuryGrantActions::unlink(),
                    self::deleteAction(DeleteAction::make()),
                ]),
            ])
            ->defaultSort(static fn (Builder $query): Builder => $query->orderByDesc('year')->orderBy('grantor'));
    }

    /**
     * Deleting a grant loses part of the association's record: a dialog with a box to tick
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
            'index' => ListGrants::route('/'),
            'create' => CreateGrant::route('/create'),
            'edit' => EditGrant::route('/{record}/edit'),
        ];
    }

    private static function followsTreasury(?GrantModel $record): bool
    {
        return $record?->followsTreasury() === true;
    }

    /**
     * The form text of an amount: from the cents the database holds (an integer) or from what the
     * person typed (kept as it is until it is saved)
     */
    private static function centsToText(mixed $state): ?string
    {
        if (is_int($state)) {
            return Euros::ofCents($state)->toFormText();
        }

        return is_string($state) && $state !== '' ? $state : null;
    }

    /** What is saved: cents, or null for a blank (only the received amount may be blank) */
    private static function textToCents(mixed $state): ?int
    {
        if (is_int($state)) {
            return $state;
        }

        return is_string($state) ? Euros::tryFromText($state)?->cents : null;
    }

    /**
     * Blank passes (only the awarded amount is required); anything else must be a plain amount
     */
    private static function amountRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            if (! is_string($value) || ! Euros::tryFromText($value) instanceof Euros) {
                $fail(self::text('validation.amount'));
            }
        };
    }

    /**
     * The awarded amount is the reason for the record: zero says nothing (the received one may be zero)
     */
    private static function positiveRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            $amount = is_string($value) ? Euros::tryFromText($value) : null;

            if ($amount instanceof Euros && $amount->cents === 0) {
                $fail(self::text('validation.awarded_positive'));
            }
        };
    }

    /** «Acta de marzo · Acta de asamblea · 15/03/2026 (borrador)» */
    private static function documentLabel(TransparencyDocumentModel $document): string
    {
        $label = $document->title.' · '.app(DocumentTypesInterface::class)->of($document->type)->name.' · '.$document->document_date->format('d/m/Y');

        return $document->status === DocumentStatus::Published ? $label : $label.' ('.self::text('draft').')';
    }

    /**
     * @param  mixed  $awarded  cents, or the text of the form
     * @param  GrantModel|null  $kept  the grant edited: amounts that came so of the treasury do not keep its words from being mended
     */
    public static function notAboveAwarded(mixed $awarded, ?GrantModel $kept = null): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($awarded, $kept): void {
            $received = is_string($value) ? Euros::tryFromText($value) : null;
            $limit = match (true) {
                is_int($awarded) => Euros::ofCents($awarded),
                is_string($awarded) => Euros::tryFromText($awarded),
                default => null,
            };

            if ($kept instanceof GrantModel && [$received?->cents, $limit?->cents] === [$kept->received_cents, $kept->awarded_cents]) {
                return;
            }

            if ($received instanceof Euros && $limit instanceof Euros && $received->cents > $limit->cents) {
                $fail(self::text('validation.received_above_awarded'));
            }
        };
    }

    /** The amount as the portal writes it, in the application's language */
    private static function money(int $cents): string
    {
        return Euros::ofCents($cents)->toDisplayText(app()->getLocale());
    }

    public static function latestYear(): int
    {
        return GrantRules::latestYear((int) app(TimezoneServiceInterface::class)->today()->format('Y'));
    }

    /**
     * @return array<int, string>
     */
    private static function yearOptions(): array
    {
        /** @var list<int> $years */
        $years = GrantModel::query()->distinct()->orderByDesc('year')->pluck('year')->all();

        return array_combine($years, array_map(strval(...), $years));
    }

    private static function text(string $key): string
    {
        return (string) __('transparency::messages.grants.'.$key);
    }
}
