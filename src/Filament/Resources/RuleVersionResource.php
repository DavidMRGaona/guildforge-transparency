<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources;

use App\Filament\Actions\RowDetailsAction;
use App\Filament\Resources\BaseResource;
use App\Filament\Support\PanelNavigationGroup;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Enums\RuleVersionStatus;
use Modules\Transparency\Domain\Rules\RuleTextParser;
use Modules\Transparency\Filament\Concerns\CapitalisesListHeading;
use Modules\Transparency\Filament\Resources\RuleVersionResource\Pages\CreateRuleVersion;
use Modules\Transparency\Filament\Resources\RuleVersionResource\Pages\EditRuleVersion;
use Modules\Transparency\Filament\Resources\RuleVersionResource\Pages\ListRuleVersions;
use Modules\Transparency\Filament\Support\FileSize;
use Modules\Transparency\Filament\Support\RuleTextPreview;
use Modules\Transparency\Filament\Support\RuleVersionActions;
use Modules\Transparency\Filament\Support\VisibleTextRule;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;

/**
 * «Asociación → Transparencia → Normas de la asociación»: the versions of the statutes and the
 * internal rules (RuleVersionPolicy, `transparency.manage`). The text is pasted whole and what was
 * recognised is shown under it before saving; every write goes through RuleVersionServiceInterface.
 * A child of the portal's entry («Transparencia», the documents' resource).
 */
final class RuleVersionResource extends BaseResource
{
    use CapitalisesListHeading;

    protected static ?string $model = RuleVersionModel::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'normas-de-la-asociacion';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): string
    {
        return PanelNavigationGroup::Association->getLabel();
    }

    /**
     * The label of the portal's entry, read from it, so the two never drift apart.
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
        return ['name'];
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof RuleVersionModel) {
            return [];
        }

        return [self::text('fields.kind') => $record->kind->label(), self::text('fields.status') => $record->status->label()];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(self::text('sections.version'))
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label(self::text('fields.name'))
                        ->helperText(self::text('helpers.name'))
                        ->required()
                        ->maxLength(120)
                        ->rules([new VisibleTextRule]),

                    Select::make('kind')
                        ->label(self::text('fields.kind'))
                        ->options(self::kindOptions())
                        ->native(false)
                        ->required()
                        ->live()
                        ->disabledOn('edit'),

                    TextEntry::make('copy')
                        ->label((string) __('transparency::messages.rules.copy.field'))
                        ->state(static fn (?RuleVersionModel $record): string => $record?->copy_bytes === null
                            ? (string) __('transparency::messages.rules.copy.none')
                            : (string) __('transparency::messages.rules.copy.present', ['size' => FileSize::format($record->copy_bytes)]))
                        ->visibleOn('edit'),
                ]),

            Section::make(self::text('sections.dates'))
                ->columns(2)
                ->visible(static fn (?RuleVersionModel $record): bool => $record instanceof RuleVersionModel && $record->status !== RuleVersionStatus::Draft)
                ->schema([
                    self::datePicker('assembly_on')
                        ->helperText(self::text('helpers.assembly_on'))
                        ->visible(static fn (?RuleVersionModel $record): bool => $record?->status === RuleVersionStatus::Proposed)
                        ->required(),

                    self::datePicker('approved_on')
                        ->visible(static fn (?RuleVersionModel $record): bool => self::isApproved($record))
                        ->required(),

                    self::datePicker('registered_on')
                        ->helperText(self::text('helpers.registered_on'))
                        ->visible(static fn (?RuleVersionModel $record): bool => self::isApproved($record) && $record?->kind->isRegistered() === true),

                    self::datePicker('repealed_on')
                        ->visible(static fn (?RuleVersionModel $record): bool => $record?->status === RuleVersionStatus::Repealed)
                        ->required(),
                ]),

            Section::make(self::text('sections.text'))
                ->description(static fn (Get $get, ?RuleVersionModel $record): ?string => match (true) {
                    self::isTextLocked($record) => null,
                    self::kindOf($get('kind')) === RuleKind::InternalRules => self::text('helpers.text').' '.self::text('helpers.text_internal_rules'),
                    default => self::text('helpers.text'),
                })
                ->schema([
                    Textarea::make('source_text')
                        ->hiddenLabel()
                        ->required()
                        ->rows(20)
                        ->maxLength(RuleTextParser::MAX_LENGTH)
                        ->live(onBlur: true)
                        ->disabled(static fn (?RuleVersionModel $record): bool => self::isTextLocked($record))
                        ->helperText(static fn (?RuleVersionModel $record): ?string => self::isTextLocked($record) ? self::text('helpers.text_locked') : null),
                ]),

            Section::make(self::text('sections.preview'))
                ->description(static fn (?RuleVersionModel $record): ?string => self::isTextLocked($record) ? null : self::text('helpers.preview'))
                ->schema([
                    Html::make(static fn (Get $get): HtmlString => RuleTextPreview::for(
                        is_string($get('source_text')) ? $get('source_text') : null,
                        self::kindOf($get('kind')),
                    )),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->withCount('articles'))
            ->columns([
                TextColumn::make('name')
                    ->label(self::text('fields.name'))
                    ->searchable()
                    ->sortable()
                    ->wrap(),

                TextColumn::make('kind')
                    ->label(self::text('fields.kind'))
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(static fn (RuleKind $state): string => $state->label())
                    ->visibleFrom('sm'),

                TextColumn::make('status')
                    ->label(self::text('fields.status'))
                    ->badge()
                    ->formatStateUsing(static fn (RuleVersionStatus $state): string => $state->label())
                    ->color(static fn (RuleVersionStatus $state): string => $state->colour()),

                TextColumn::make('date')
                    ->label(self::text('fields.date'))
                    ->state(static fn (RuleVersionModel $record): ?string => match ($record->status) {
                        RuleVersionStatus::Draft => null,
                        RuleVersionStatus::Proposed => $record->assembly_on?->format('Y-m-d'),
                        RuleVersionStatus::InForce, RuleVersionStatus::Repealed => $record->approved_on?->format('Y-m-d'),
                    })
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->tooltip(self::text('helpers.date'))
                    ->visibleFrom('md'),

                TextColumn::make('articles_count')
                    ->label(self::text('fields.articles'))
                    ->alignCenter()
                    ->visibleFrom('xl'),

                TextColumn::make('updated_at')
                    ->label(self::text('fields.updated_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->visibleFrom('2xl'),
            ])
            ->filters([
                SelectFilter::make('kind')
                    ->label(self::text('fields.kind'))
                    ->options(self::kindOptions()),
                SelectFilter::make('status')
                    ->label(self::text('fields.status'))
                    ->options(array_combine(
                        array_map(static fn (RuleVersionStatus $status): string => $status->value, RuleVersionStatus::cases()),
                        array_map(static fn (RuleVersionStatus $status): string => $status->label(), RuleVersionStatus::cases()),
                    )),
            ])
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    EditAction::make(),
                    ...RuleVersionActions::all(),
                ]),
            ])
            ->defaultSort('updated_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRuleVersions::route('/'),
            'create' => CreateRuleVersion::route('/create'),
            'edit' => EditRuleVersion::route('/{record}/edit'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function kindOptions(): array
    {
        return array_combine(
            array_map(static fn (RuleKind $kind): string => $kind->value, RuleKind::cases()),
            array_map(static fn (RuleKind $kind): string => $kind->label(), RuleKind::cases()),
        );
    }

    public static function datePicker(string $name): DatePicker
    {
        return DatePicker::make($name)
            ->label(self::text('fields.'.$name))
            ->native(false)
            ->displayFormat('d/m/Y');
    }

    /** A version in force or repealed keeps its text: only a new version changes it */
    private static function isTextLocked(?RuleVersionModel $record): bool
    {
        return $record instanceof RuleVersionModel && ! $record->status->allowsTextChanges();
    }

    /**
     * The kind chosen in the form; the statutes until one is.
     */
    private static function kindOf(mixed $value): RuleKind
    {
        return match (true) {
            $value instanceof RuleKind => $value,
            is_string($value) => RuleKind::tryFrom($value) ?? RuleKind::Statutes,
            default => RuleKind::Statutes,
        };
    }

    private static function isApproved(?RuleVersionModel $record): bool
    {
        return $record?->status === RuleVersionStatus::InForce || $record?->status === RuleVersionStatus::Repealed;
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    public static function text(string $key, array $replace = []): string
    {
        return (string) __('transparency::messages.rules.resource.'.$key, $replace);
    }
}
