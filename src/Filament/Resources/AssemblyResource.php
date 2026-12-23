<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources;

use App\Application\Services\TimezoneServiceInterface;
use App\Filament\Actions\RowDetailsAction;
use App\Filament\Resources\BaseResource;
use App\Filament\Support\PanelNavigationGroup;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Transparency\Application\Services\AssemblyNoticesInterface;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Application\Services\PortalAssembliesInterface;
use Modules\Transparency\Application\Support\SecondCallText;
use Modules\Transparency\Domain\AssemblyRules;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Filament\Concerns\CapitalisesListHeading;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\CreateAssembly;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\EditAssembly;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\ListAssemblies;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\CreateTransparencyDocument;
use Modules\Transparency\Filament\Support\SilentNotice;
use Modules\Transparency\Filament\Support\VisibleTextRule;
use Modules\Transparency\Infrastructure\Notices\AssemblyNews;
use Modules\Transparency\Infrastructure\Notices\Models\AssemblyNoticeModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;

/**
 * «Asociación → Transparencia → Asambleas»: the association's general assemblies, written with
 * `transparency.manage` (AssemblyPolicy). The date is typed and shown in the display zone and kept
 * as an instant in the storage zone (Filament's zone is the display one). The portal shows the next
 * one still called. Cancelling («Desconvocar») and deleting ask for a ticked box; the form never
 * cancels, so nobody cancels without it.
 */
final class AssemblyResource extends BaseResource
{
    use CapitalisesListHeading;

    protected static ?string $model = AssemblyModel::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    // Under «Transparencia» (group «Asociación», slot 30); among its siblings: rules 10, board 20,
    // assemblies 30, grants 40, requests 50, proposals 60
    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'asambleas';

    public const string CANCEL_ACTION = 'cancelAssembly';

    public const string ADD_MINUTES_ACTION = 'addMinutes';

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
     * An assembly has no name of its own: «Asamblea general ordinaria del 01/03/2027 19:00»
     */
    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof AssemblyModel ? self::title($record) : parent::getRecordTitle($record);
    }

    /** «Asamblea general ordinaria del 01/03/2027 19:00», with the time in the display zone */
    public static function title(AssemblyModel $record): string
    {
        return self::text('record_title', [
            'title' => $record->kind->title(),
            'date' => app(TimezoneServiceInterface::class)->format($record->held_at),
        ]);
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        // The link too, so an online-only assembly is found
        return ['place', 'online_url'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(2)
                ->schema([
                    ToggleButtons::make('kind')
                        ->label(self::text('fields.kind'))
                        ->options(AssemblyKind::options())
                        ->default(AssemblyKind::Ordinary->value)
                        ->inline()
                        ->required()
                        ->in(array_keys(AssemblyKind::options()))
                        ->columnSpanFull(),

                    DateTimePicker::make('held_at')
                        ->label(self::text('fields.held_at'))
                        ->helperText(self::text('helpers.held_at'))
                        ->native(false)
                        ->seconds(false)
                        ->displayFormat('d/m/Y H:i')
                        ->required(),

                    DateTimePicker::make('second_call_at')
                        ->label(self::text('fields.second_call_at'))
                        ->helperText(self::text('helpers.second_call_at'))
                        ->native(false)
                        ->seconds(false)
                        ->displayFormat('d/m/Y H:i')
                        ->nullable()
                        ->live()
                        ->suffixAction(self::clearAction('second_call_at'))
                        ->rules([static fn (Get $get): Closure => self::secondCallRule($get('held_at'), $get('second_call_at'))]),

                    TextInput::make('place')
                        ->label(self::text('fields.place'))
                        ->helperText(self::text('helpers.place'))
                        ->maxLength(AssemblyRules::PLACE_MAX_LENGTH)
                        ->rules([new VisibleTextRule(plainLine: true)])
                        ->requiredWithout('online_url')
                        ->validationMessages(['required_without' => self::text('validation.place_or_link')]),

                    TextInput::make('online_url')
                        ->label(self::text('fields.online_url'))
                        ->helperText(self::text('helpers.online_url'))
                        ->maxLength(AssemblyRules::ONLINE_URL_MAX_LENGTH)
                        ->requiredWithout('place')
                        ->validationMessages(['required_without' => self::text('validation.place_or_link')])
                        ->rules([self::onlineUrlRule(...)]),

                    Repeater::make('agenda')
                        ->label(self::text('fields.agenda'))
                        ->helperText(self::text('helpers.agenda', ['max' => AssemblyRules::AGENDA_MAX_ITEMS]))
                        ->simple(
                            TextInput::make('item')
                                ->label(self::text('fields.agenda_item'))
                                ->required()
                                ->maxLength(AssemblyRules::AGENDA_ITEM_MAX_LENGTH)
                                ->rules([new VisibleTextRule(plainLine: true)]),
                        )
                        ->addActionLabel(self::text('actions.add_item'))
                        ->required()
                        ->minItems(1)
                        ->maxItems(AssemblyRules::AGENDA_MAX_ITEMS)
                        ->reorderable()
                        ->defaultItems(1)
                        ->columnSpanFull(),

                    Select::make('notice_document_id')
                        ->label(self::text('fields.notice'))
                        ->helperText(self::text('helpers.notice'))
                        ->options(static fn (?AssemblyModel $record): array => self::noticeOptions($record))
                        ->native(false)
                        ->searchable()
                        ->nullable()
                        ->in(static fn (?AssemblyModel $record): array => array_keys(self::noticeOptions($record))),

                    DatePicker::make('proposals_until')
                        ->label(self::text('fields.proposals_until'))
                        ->helperText(self::text('helpers.proposals_until'))
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->nullable()
                        ->live()
                        ->suffixAction(self::clearAction('proposals_until'))
                        ->rules([static fn (Get $get): Closure => self::proposalsUntilRule($get('held_at'))]),

                    ToggleButtons::make('status')
                        ->label(self::text('fields.status'))
                        ->helperText(self::text('helpers.status'))
                        ->options(static fn (?AssemblyModel $record): array => self::statusOptions($record))
                        ->colors([
                            AssemblyStatus::Called->value => AssemblyStatus::Called->colour(),
                            AssemblyStatus::Held->value => AssemblyStatus::Held->colour(),
                            AssemblyStatus::Cancelled->value => AssemblyStatus::Cancelled->colour(),
                        ])
                        ->default(AssemblyStatus::Called->value)
                        ->inline()
                        ->required()
                        ->live()
                        ->in(static fn (?AssemblyModel $record): array => array_keys(self::statusOptions($record)))
                        ->rules([static fn (Get $get): Closure => self::heldRule($get('held_at'))]),

                    SilentNotice::boxInForm('assembly')
                        ->visible(static fn (Get $get): bool => $get('status') === AssemblyStatus::Called || $get('status') === AssemblyStatus::Called->value),
                ]),
        ]);
    }

    /**
     * Empties an optional date: the picker itself only does with a key phones do not have
     */
    private static function clearAction(string $field): Action
    {
        return Action::make('clear_'.$field)
            ->label(self::text('actions.clear_'.$field))
            ->icon('heroicon-m-x-mark')
            ->color('gray')
            // The button goes with the date: whoever is on it goes to the field, not to the top of the
            // page. Written `@click`: Filament keeps `x-on:click` for its own and drops this one
            ->extraAttributes(['@click' => "\$el.closest('.fi-input-wrp')?.querySelector('.fi-fo-date-time-picker-trigger')?.focus()"])
            ->visible(static fn (Get $get): bool => filled($get($field)))
            ->action(static fn (Set $set): mixed => $set($field, null));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('held_at')
                    ->label(self::text('fields.held_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                TextColumn::make('second_call_at')
                    ->label(self::text('fields.second_call_at'))
                    ->state(static fn (AssemblyModel $record): ?string => $record->second_call_at instanceof Carbon
                        ? app(SecondCallText::class)->write($record->second_call_at, $record->held_at)
                        : null)
                    ->placeholder('—')
                    ->visibleFrom('2xl'),

                TextColumn::make('status')
                    ->label(self::text('fields.status'))
                    ->badge()
                    ->formatStateUsing(static fn (AssemblyStatus $state): string => $state->label())
                    ->color(static fn (AssemblyStatus $state): string => $state->colour()),

                TextColumn::make('kind')
                    ->label(self::text('fields.kind'))
                    ->formatStateUsing(static fn (AssemblyKind $state): string => $state->label())
                    ->visibleFrom('sm'),

                TextColumn::make('place')
                    ->label(self::text('fields.place'))
                    ->placeholder(self::text('online'))
                    ->searchable()
                    ->wrap()
                    ->visibleFrom('md'),

                TextColumn::make('notice')
                    ->label(self::text('fields.notice'))
                    ->state(static fn (AssemblyModel $record): ?string => $record->noticeDocument?->title)
                    ->placeholder('—')
                    ->wrap()
                    ->visibleFrom('xl'),
            ])
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('noticeDocument'))
            ->filters([
                SelectFilter::make('status')
                    ->label(self::text('fields.status'))
                    ->options(AssemblyStatus::options()),

                SelectFilter::make('kind')
                    ->label(self::text('fields.kind'))
                    ->options(AssemblyKind::options()),

                SelectFilter::make('when')
                    ->label(self::text('filters.when'))
                    ->options([
                        'upcoming' => self::text('filters.upcoming'),
                        'past' => self::text('filters.past'),
                    ])
                    ->query(self::filterByWhen(...)),
            ])
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    EditAction::make(),
                    self::addMinutesAction(),
                    self::cancelAction(),
                    self::deleteAction(DeleteAction::make()),
                ]),
            ])
            ->defaultSort('held_at', 'desc');
    }

    /**
     * @param  Builder<AssemblyModel>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<AssemblyModel>
     */
    public static function filterByWhen(Builder $query, array $data): Builder
    {
        // The portal's cut: from the start of today in the display zone, by the last call
        $cut = app(PortalAssembliesInterface::class)->stillToComeFrom();

        return match ($data['value'] ?? null) {
            'upcoming' => $query->stillToCome($cut),
            'past' => $query->alreadyPast($cut),
            default => $query,
        };
    }

    /**
     * The past assemblies (the filter's «Pasadas») nobody has marked as held or cancelled, newest
     * first: members see them nowhere until somebody does.
     *
     * @return Collection<int, AssemblyModel>
     */
    public static function pastStillCalled(): Collection
    {
        return AssemblyModel::query()
            ->where('status', AssemblyStatus::Called->value)
            ->alreadyPast(app(PortalAssembliesInterface::class)->stillToComeFrom())
            ->orderByDesc('held_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * «Añadir acta»: the form of a new document with the kind and this assembly chosen. Only for one
     * held, or already started and not marked yet, and for whoever may add documents. Not while the
     * type of the minutes is not used: the form would not offer it.
     */
    public static function addMinutesAction(): Action
    {
        return Action::make(self::ADD_MINUTES_ACTION)
            ->label(self::text('actions.add_minutes'))
            ->icon('heroicon-o-document-plus')
            ->color('gray')
            ->visible(static fn (AssemblyModel $record): bool => match ($record->status) {
                AssemblyStatus::Held => true,
                AssemblyStatus::Called => ! $record->held_at->isFuture(),
                AssemblyStatus::Cancelled => false,
            } && app(DocumentTypesInterface::class)->find(DocumentType::Minutes->value)?->inUse === true)
            ->authorize(static fn (): bool => TransparencyDocumentResource::canCreate())
            ->url(static fn (AssemblyModel $record): string => CreateTransparencyDocument::urlForMinutesOf($record));
    }

    /**
     * «Desconvocar»: only a called assembly, with a dialog and a box to tick. The status changes
     * only while it is still called, so two people cancelling at once change it once.
     */
    public static function cancelAction(): Action
    {
        return Action::make(self::CANCEL_ACTION)
            ->label(self::text('cancel.label'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(static fn (AssemblyModel $record): bool => $record->status === AssemblyStatus::Called)
            ->authorize(static fn (AssemblyModel $record): bool => self::canEdit($record))
            ->modalHeading(self::text('cancel.heading'))
            ->modalDescription(self::text('cancel.description'))
            ->modalSubmitActionLabel(self::text('cancel.submit'))
            ->schema([
                SilentNotice::box('cancel')
                    ->visible(self::isStillToCome(...)),
                Checkbox::make('confirmation')
                    ->label(self::text('cancel.confirmation'))
                    ->accepted()
                    ->required(),
            ])
            ->successNotificationTitle(self::text('cancel.done'))
            ->failureNotificationTitle(self::text('cancel.failed'))
            ->action(static function (AssemblyModel $record, array $data, Action $action): void {
                $changed = self::saving(
                    SilentNotice::isTicked($data),
                    static fn (): bool => self::changeStatus($record->id, AssemblyStatus::Called, AssemblyStatus::Cancelled),
                );
                $record->refresh();

                $changed ? $action->success() : $action->failure();
            });
    }

    /**
     * Deleting cannot be undone: a dialog with a box to tick
     */
    public static function deleteAction(DeleteAction $action): DeleteAction
    {
        return $action
            ->modalDescription(static function (AssemblyModel $record): string {
                $minutes = $record->minutes()->count();

                return self::text('delete.description')
                    .($minutes > 0 ? ' '.trans_choice('transparency::messages.assemblies.delete.minutes', $minutes, ['count' => $minutes]) : '');
            })
            ->schema([
                SilentNotice::box('delete')
                    ->visible(self::isStillToCome(...)),
                Checkbox::make('confirmation')
                    ->label(self::text('delete.confirmation'))
                    ->accepted()
                    ->required(),
            ])
            ->using(static fn (AssemblyModel $record, array $data): bool => self::saving(
                SilentNotice::isTicked($data),
                static fn (): bool => (bool) $record->delete(),
            ));
    }

    /**
     * Runs a save, telling the members or not, in one transaction with what it keeps for them: neither
     * is stored without the other
     *
     * @template T
     *
     * @param  Closure(): T  $save
     * @return T
     */
    public static function saving(bool $silently, Closure $save): mixed
    {
        return DB::transaction(static fn (): mixed => $silently ? app(AssemblyNoticesInterface::class)->silently($save) : $save());
    }

    /**
     * Changes the status only while the stored one, locked, is still $from: false when somebody
     * changed it meanwhile.
     */
    public static function changeStatus(string $id, AssemblyStatus $from, AssemblyStatus $to): bool
    {
        return DB::transaction(static function () use ($id, $from, $to): bool {
            $assembly = AssemblyModel::query()->lockForUpdate()->find($id);

            return $assembly?->status === $from && $assembly->update(['status' => $to]);
        });
    }

    /**
     * Held means it took place, and members read it as the latest: never one whose date, now or as
     * another form has just left it, is still to come.
     */
    public static function isHeldTooSoon(AssemblyModel $assembly): bool
    {
        return $assembly->status === AssemblyStatus::Held && $assembly->held_at->isFuture();
    }

    /** Its second call is not after the first one */
    public static function isSecondCallTooSoon(AssemblyModel $assembly): bool
    {
        return $assembly->second_call_at instanceof Carbon && $assembly->second_call_at->lte($assembly->held_at);
    }

    /** Its last day for proposals is after its own, in the display zone */
    public static function takesProposalsTooLong(AssemblyModel $assembly): bool
    {
        $until = $assembly->proposals_until?->format('Y-m-d');

        return $until !== null && $until > self::displayDay($assembly->held_at);
    }

    private static function displayDay(Carbon $instant): string
    {
        return app(TimezoneServiceInterface::class)->toDisplay($instant)->format('Y-m-d');
    }

    /**
     * Cancelling or deleting it tells the members, or would if they had heard of it: the box to say
     * nothing goes with it.
     */
    private static function isStillToCome(AssemblyModel $record): bool
    {
        $plan = $record->plan();
        $notice = AssemblyNoticeModel::query()->find($record->id);

        return ($plan->status === AssemblyStatus::Called && ! $plan->isPast(now()->toDateTimeImmutable()))
            || ($notice instanceof AssemblyNoticeModel && AssemblyNews::ofCallingOff($notice, $plan) instanceof AssemblyNews);
    }

    /**
     * The form's state as it is kept: cleaned texts, a blank one as nothing, the link as the rule
     * keeps it and the agenda as a list of cleaned lines.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalise(array $data): array
    {
        $notice = $data['notice_document_id'] ?? null;

        return [
            ...$data,
            'place' => AssemblyRules::place($data['place'] ?? null),
            'online_url' => AssemblyRules::onlineUrl($data['online_url'] ?? null),
            'agenda' => AssemblyRules::agenda($data['agenda'] ?? []),
            'notice_document_id' => is_string($notice) && $notice !== '' ? Str::lower($notice) : null,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAssemblies::route('/'),
            'create' => CreateAssembly::route('/create'),
            'edit' => EditAssembly::route('/{record}/edit'),
        ];
    }

    /**
     * The notices of the archive, newest first, published or not (a notice is often published
     * after the assembly is written down); the one the assembly already holds is kept even if it
     * is no longer a notice, so the form can still be saved.
     *
     * @return array<string, string>
     */
    private static function noticeOptions(?AssemblyModel $record): array
    {
        $documents = TransparencyDocumentModel::query()
            ->where(static function (Builder $query) use ($record): void {
                $query->where('type', DocumentType::Notices->value);

                if ($record?->notice_document_id !== null) {
                    $query->orWhereKey($record->notice_document_id);
                }
            })
            ->orderByDesc('document_date')
            ->orderByDesc('created_at')
            ->get(['id', 'title', 'document_date', 'status']);

        $options = [];

        foreach ($documents as $document) {
            $options[$document->id] = self::text($document->status === DocumentStatus::Draft ? 'notice_option_draft' : 'notice_option', [
                'title' => $document->title,
                'date' => $document->document_date->format('d/m/Y'),
            ]);
        }

        return $options;
    }

    /**
     * Called and held; cancelled only for an assembly that already is, so it can be kept so or
     * called again. Cancelling itself is the action with its box.
     *
     * @return array<string, string>
     */
    private static function statusOptions(?AssemblyModel $record): array
    {
        $options = [
            AssemblyStatus::Called->value => AssemblyStatus::Called->label(),
            AssemblyStatus::Held->value => AssemblyStatus::Held->label(),
        ];

        if ($record?->getOriginal('status') === AssemblyStatus::Cancelled) {
            $options[AssemblyStatus::Cancelled->value] = AssemblyStatus::Cancelled->label();
        }

        return $options;
    }

    /**
     * @param  mixed  $heldAt  the date in the form, which the picker gives in the storage zone
     */
    private static function heldRule(mixed $heldAt): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($heldAt): void {
            if ($value !== AssemblyStatus::Held && $value !== AssemblyStatus::Held->value) {
                return;
            }

            // A date missing or impossible has its own error
            if (self::instantOf($heldAt)?->isFuture() === true) {
                $fail(self::text('validation.held_not_started'));
            }
        };
    }

    private static function instantOf(mixed $value): ?Carbon
    {
        try {
            return is_string($value) && $value !== '' ? Carbon::parse($value) : null;
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Compared as instants, never as they are written: the clocks may change between the two
     *
     * @param  mixed  $heldAt  both dates in the form, which the picker gives in the storage zone
     */
    private static function secondCallRule(mixed $heldAt, mixed $secondCallAt): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($heldAt, $secondCallAt): void {
            $first = self::instantOf($heldAt);
            $second = self::instantOf($secondCallAt);

            // A date missing or impossible has its own error
            if ($first instanceof Carbon && $second instanceof Carbon && $second->lte($first)) {
                $fail(self::text('validation.second_call_at'));
            }
        };
    }

    /**
     * A calendar day, never after the assembly's own in the display zone
     *
     * @param  mixed  $heldAt  the date in the form, which the picker gives in the storage zone
     */
    private static function proposalsUntilRule(mixed $heldAt): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($heldAt): void {
            $assembly = self::instantOf($heldAt);

            // A date missing or impossible has its own error
            if (! $assembly instanceof Carbon || ! is_string($value) || $value === '') {
                return;
            }

            if (substr($value, 0, 10) > self::displayDay($assembly)) {
                $fail(self::text('validation.proposals_until'));
            }
        };
    }

    private static function onlineUrlRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || (is_string($value) && trim($value) === '')) {
                return;
            }

            if (AssemblyRules::onlineUrl($value) === null) {
                $fail(self::text('validation.online_url'));
            }
        };
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private static function text(string $key, array $replace = []): string
    {
        return (string) __('transparency::messages.assemblies.'.$key, $replace);
    }
}
