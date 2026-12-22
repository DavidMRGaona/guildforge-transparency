<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources;

use App\Application\Services\TimezoneServiceInterface;
use App\Filament\Actions\RowDetailsAction;
use App\Filament\Resources\BaseResource;
use App\Filament\Support\PanelNavigationGroup;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Modules\Transparency\Application\Services\AgendaProposalServiceInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\ProposalStatus;
use Modules\Transparency\Domain\ProposalRules;
use Modules\Transparency\Filament\Concerns\CapitalisesListHeading;
use Modules\Transparency\Filament\Resources\AgendaProposalResource\Pages\ListAgendaProposals;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;

/**
 * «Asociación → Transparencia → Propuestas para el orden del día»: the items members propose to the
 * board. Listed with `transparency.manage` (AgendaProposalPolicy); nobody creates or edits one here,
 * the board closes it with a written answer («Aceptar» or «Rechazar»), which tells its author.
 * Accepting writes nothing in the agenda, and the dialog says so. Who proposes is shown by public
 * name, never by email.
 */
final class AgendaProposalResource extends BaseResource
{
    use CapitalisesListHeading;

    public const string ACCEPT_ACTION = 'acceptProposal';

    public const string REJECT_ACTION = 'rejectProposal';

    protected static ?string $model = AgendaProposalModel::class;

    protected static ?string $recordTitleAttribute = 'point';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-light-bulb';

    // Last of the siblings under «Transparencia», after the requests (50)
    protected static ?int $navigationSort = 60;

    protected static ?string $slug = 'propuestas-para-el-orden-del-dia';

    public static function getNavigationGroup(): string
    {
        return PanelNavigationGroup::Association->getLabel();
    }

    /**
     * Under «Transparencia» (the module's own entry), in the same group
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

    public static function getNavigationBadge(): ?string
    {
        if (! self::canViewAny()) {
            return null;
        }

        $pending = app(AgendaProposalServiceInterface::class)->pendingCount();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return self::text('pending_badge');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('proposer');
    }

    /**
     * @return array<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['point'];
    }

    /**
     * @return array<string, string|Htmlable>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return $record instanceof AgendaProposalModel
            ? [self::text('fields.proposer') => self::publicName($record->proposer)]
            : [];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with(['proposer', 'closer', 'assembly']))
            ->columns([
                TextColumn::make('point')
                    ->label(self::text('fields.point'))
                    ->searchable()
                    ->wrap(),

                TextColumn::make('proposer')
                    ->label(self::text('fields.proposer'))
                    ->state(static fn (AgendaProposalModel $record): string => self::publicName($record->proposer))
                    ->searchable(query: static fn (Builder $query, string $search): Builder => $query->whereHas(
                        'proposer',
                        // Lower case on both sides, with the wildcards of the term escaped (as the core's linkable records do)
                        static fn (Builder $proposer): Builder => $proposer->whereRaw(
                            "LOWER(display_name) LIKE ? ESCAPE '\\'",
                            ['%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search)).'%'],
                        ),
                    ))
                    ->wrap()
                    ->visibleFrom('md'),

                TextColumn::make('status')
                    ->label(self::text('fields.status'))
                    ->formatStateUsing(static fn (ProposalStatus $state): string => $state->label())
                    ->color(static fn (ProposalStatus $state): string => $state->colour())
                    ->badge(),

                TextColumn::make('assembly')
                    ->label(self::text('fields.assembly'))
                    ->state(self::assemblyName(...))
                    ->wrap()
                    ->visibleFrom('xl'),

                TextColumn::make('created_at')
                    ->label(self::text('fields.created_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->visibleFrom('2xl'),

                TextColumn::make('reason')
                    ->label(self::text('fields.reason'))
                    ->wrap()
                    ->visibleFrom('2xl'),

                TextColumn::make('response')
                    ->label(self::text('fields.response'))
                    ->wrap()
                    ->placeholder('—')
                    ->visibleFrom('2xl'),

                TextColumn::make('closer')
                    ->label(self::text('fields.closed_by'))
                    ->state(static fn (AgendaProposalModel $record): ?string => $record->closer instanceof UserModel ? self::publicName($record->closer) : null)
                    ->placeholder('—')
                    ->visibleFrom('2xl'),

                TextColumn::make('closed_at')
                    ->label(self::text('fields.closed_at'))
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->visibleFrom('2xl'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(self::text('fields.status'))
                    ->options(array_combine(
                        array_column(ProposalStatus::cases(), 'value'),
                        array_map(static fn (ProposalStatus $status): string => $status->label(), ProposalStatus::cases()),
                    )),
            ])
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    self::closeAction(self::ACCEPT_ACTION, ProposalStatus::Accepted, 'heroicon-o-check-circle'),
                    self::closeAction(self::REJECT_ACTION, ProposalStatus::Rejected, 'heroicon-o-x-circle'),
                ]),
            ])
            ->emptyStateDescription(static fn (): ?string => app(PortalSettingsInterface::class)->takesAgendaProposals() ? null : self::text('empty_off'))
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAgendaProposals::route('/'),
        ];
    }

    /**
     * Closing needs the written answer and, since it is for good, a ticked box. Only a pending
     * proposal shows it; of two people closing the same one, the service lets the first win and the
     * other is told.
     */
    private static function closeAction(string $name, ProposalStatus $outcome, string $icon): Action
    {
        $key = 'actions.'.$outcome->value;

        return Action::make($name)
            ->label(self::text($key.'.label'))
            ->icon($icon)
            ->color($outcome->colour())
            ->visible(static fn (AgendaProposalModel $record): bool => $record->status === ProposalStatus::Pending && Gate::allows('close', $record))
            ->modalHeading(self::text($key.'.heading'))
            ->modalDescription(self::text($key.'.description'))
            ->modalSubmitActionLabel(self::text($key.'.label'))
            ->schema([
                Textarea::make('response')
                    ->label(self::text('fields.response'))
                    ->helperText(self::text('actions.response_helper'))
                    ->required()
                    ->rows(5)
                    ->maxLength(ProposalRules::RESPONSE_MAX_LENGTH)
                    // An answer made only of invisible characters is empty once cleaned
                    ->rules([
                        static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                            if (is_string($value) && ProposalRules::response($value) === '') {
                                $fail(self::text('actions.response_empty'));
                            }
                        },
                    ]),
                Checkbox::make('confirmation')
                    ->label(self::text('actions.confirmation'))
                    ->accepted()
                    ->required(),
            ])
            ->action(static function (AgendaProposalModel $record, array $data) use ($outcome): void {
                abort_unless(Gate::allows('close', $record), 403);

                $closed = app(AgendaProposalServiceInterface::class)->close(
                    $record->id,
                    (string) Auth::id(),
                    $outcome,
                    (string) ($data['response'] ?? ''),
                );

                if ($closed) {
                    Notification::make()->success()->title(self::text('actions.closed'))->send();

                    return;
                }

                // Not closed: gone (its author was anonymized meanwhile) or somebody closed it first
                Notification::make()->warning()->title(self::text(
                    AgendaProposalModel::query()->whereKey($record->id)->exists() ? 'actions.already_closed' : 'actions.gone',
                ))->send();
            });
    }

    /**
     * «Asamblea general ordinaria del 01/03/2027», saying when it is no longer to be held
     */
    private static function assemblyName(AgendaProposalModel $record): string
    {
        $assembly = $record->intendedAssembly();

        if (! $assembly instanceof AssemblyModel) {
            return self::text('no_assembly');
        }

        $name = (string) __('transparency::messages.assemblies.record_title', [
            'title' => $assembly->kind->title(),
            'date' => app(TimezoneServiceInterface::class)->format($assembly->held_at, 'd/m/Y'),
        ]);

        return match (true) {
            ! $assembly->exists => self::text('assembly_deleted', ['assembly' => $name]),
            $assembly->status === AssemblyStatus::Cancelled => self::text('assembly_cancelled', ['assembly' => $name]),
            default => $name,
        };
    }

    private static function publicName(?UserModel $user): string
    {
        $name = $user?->display_name;

        return is_string($name) && $name !== '' ? $name : self::text('unknown_member');
    }

    /**
     * @param  array<string, string>  $replace
     */
    private static function text(string $key, array $replace = []): string
    {
        return (string) __('transparency::messages.proposals.panel.'.$key, $replace);
    }
}
