<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources;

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
use Modules\Transparency\Application\Services\DocumentRequestServiceInterface;
use Modules\Transparency\Domain\Enums\RequestStatus;
use Modules\Transparency\Domain\ValueObjects\RequestText;
use Modules\Transparency\Filament\Concerns\CapitalisesListHeading;
use Modules\Transparency\Filament\Resources\DocumentRequestResource\Pages\ListDocumentRequests;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;

/**
 * «Asociación → Transparencia → Solicitudes de documentación»: what members ask the board for
 * (LO 1/2002, art. 14.2). Listed with `transparency.manage` (DocumentRequestPolicy); nobody creates
 * or edits a request here, the board closes it with a written answer («Atender» or «Rechazar»),
 * which tells the member. Who asked is shown by public name, never by email.
 */
final class DocumentRequestResource extends BaseResource
{
    use CapitalisesListHeading;

    public const string GRANT_ACTION = 'grantRequest';

    public const string REJECT_ACTION = 'rejectRequest';

    protected static ?string $model = DocumentRequestModel::class;

    protected static ?string $recordTitleAttribute = 'document';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'solicitudes-de-documentacion';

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

        $pending = app(DocumentRequestServiceInterface::class)->pendingCount();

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
        return parent::getGlobalSearchEloquentQuery()->with('requester');
    }

    /**
     * @return array<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['document'];
    }

    /**
     * @return array<string, string|Htmlable>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return $record instanceof DocumentRequestModel
            ? [self::text('fields.requester') => self::requesterName($record)]
            : [];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with(['requester', 'closer']))
            ->columns([
                TextColumn::make('document')
                    ->label(self::text('fields.document'))
                    ->searchable()
                    ->wrap(),

                TextColumn::make('requester')
                    ->label(self::text('fields.requester'))
                    ->state(static fn (DocumentRequestModel $record): string => self::requesterName($record))
                    ->searchable(query: static fn (Builder $query, string $search): Builder => $query->whereHas(
                        'requester',
                        // Lower case on both sides, with the wildcards of the term escaped (as the core's linkable records do)
                        static fn (Builder $requester): Builder => $requester->whereRaw(
                            "LOWER(display_name) LIKE ? ESCAPE '\\'",
                            ['%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search)).'%'],
                        ),
                    ))
                    ->wrap()
                    ->visibleFrom('md'),

                TextColumn::make('status')
                    ->label(self::text('fields.status'))
                    ->formatStateUsing(static fn (RequestStatus $state): string => self::text('statuses.'.$state->value))
                    ->color(static fn (RequestStatus $state): string => match ($state) {
                        RequestStatus::Pending => 'warning',
                        RequestStatus::Granted => 'success',
                        RequestStatus::Rejected => 'danger',
                    })
                    ->badge(),

                TextColumn::make('created_at')
                    ->label(self::text('fields.created_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->visibleFrom('xl'),

                TextColumn::make('purpose')
                    ->label(self::text('fields.purpose'))
                    ->wrap()
                    ->visibleFrom('2xl'),

                TextColumn::make('response')
                    ->label(self::text('fields.response'))
                    ->wrap()
                    ->placeholder('—')
                    ->visibleFrom('2xl'),

                TextColumn::make('closer')
                    ->label(self::text('fields.closed_by'))
                    ->state(static fn (DocumentRequestModel $record): ?string => $record->closer instanceof UserModel ? self::publicName($record->closer) : null)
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
                        array_map(static fn (RequestStatus $status): string => $status->value, RequestStatus::cases()),
                        array_map(static fn (RequestStatus $status): string => self::text('statuses.'.$status->value), RequestStatus::cases()),
                    )),
            ])
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    self::closeAction(self::GRANT_ACTION, RequestStatus::Granted, 'heroicon-o-check-circle', 'success'),
                    self::closeAction(self::REJECT_ACTION, RequestStatus::Rejected, 'heroicon-o-x-circle', 'danger'),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDocumentRequests::route('/'),
        ];
    }

    /**
     * Closing needs the written answer and, since it is for good, a ticked box. Only a pending
     * request shows it; of two people closing the same one, the service lets the first win and the
     * other is told.
     */
    private static function closeAction(string $name, RequestStatus $outcome, string $icon, string $color): Action
    {
        $key = $outcome->value;

        return Action::make($name)
            ->label(self::text('actions.'.$key.'.label'))
            ->icon($icon)
            ->color($color)
            ->visible(static fn (DocumentRequestModel $record): bool => $record->status === RequestStatus::Pending && Gate::allows('close', $record))
            ->modalHeading(self::text('actions.'.$key.'.heading'))
            ->modalDescription(self::text('actions.close_description'))
            ->modalSubmitActionLabel(self::text('actions.'.$key.'.submit'))
            ->schema([
                Textarea::make('response')
                    ->label(self::text('fields.response'))
                    ->helperText(self::text('actions.response_helper'))
                    ->required()
                    ->rows(5)
                    ->maxLength(RequestText::RESPONSE_MAX_LENGTH)
                    // An answer made only of invisible characters is empty once cleaned
                    ->rules([
                        static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                            if (is_string($value) && RequestText::paragraphs($value, RequestText::RESPONSE_MAX_LENGTH)->isEmpty()) {
                                $fail(self::text('actions.response_empty'));
                            }
                        },
                    ]),
                Checkbox::make('confirmation')
                    ->label(self::text('actions.confirmation'))
                    ->accepted()
                    ->required(),
            ])
            ->action(static function (DocumentRequestModel $record, array $data) use ($outcome): void {
                abort_unless(Gate::allows('close', $record), 403);

                $closed = app(DocumentRequestServiceInterface::class)->close(
                    $record->id,
                    (string) Auth::id(),
                    $outcome,
                    (string) ($data['response'] ?? ''),
                );

                if ($closed) {
                    Notification::make()->success()->title(self::text('actions.closed'))->send();

                    return;
                }

                // Not closed: gone (its member was anonymized meanwhile) or somebody closed it first
                Notification::make()->warning()->title(self::text(
                    DocumentRequestModel::query()->whereKey($record->id)->exists() ? 'actions.already_closed' : 'actions.gone',
                ))->send();
            });
    }

    private static function requesterName(DocumentRequestModel $record): string
    {
        return $record->requester instanceof UserModel
            ? self::publicName($record->requester)
            : self::text('unknown_member');
    }

    private static function publicName(UserModel $user): string
    {
        $name = $user->display_name;

        return is_string($name) && $name !== '' ? $name : self::text('unknown_member');
    }

    private static function text(string $key): string
    {
        return (string) __('transparency::messages.requests.panel.'.$key);
    }
}
