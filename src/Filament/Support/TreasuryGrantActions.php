<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Support;

use App\Application\Association\Grants\DTOs\ReceivedGrantDTO;
use App\Application\Association\Grants\Enums\ReceivedGrantsOutcome;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\StateCasts\OptionStateCast;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Modules\Transparency\Application\DTOs\GrantTextsDTO;
use Modules\Transparency\Application\DTOs\ReceivedByHandDTO;
use Modules\Transparency\Application\DTOs\ReceivedSeenDTO;
use Modules\Transparency\Application\Services\FollowedGrantsInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\PortalAudience;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Exceptions\GrantFollowRefusedException;
use Modules\Transparency\Domain\GrantRules;
use Modules\Transparency\Domain\ValueObjects\Euros;
use Modules\Transparency\Domain\ValueObjects\OneLineText;
use Modules\Transparency\Filament\Resources\GrantResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;

/**
 * What the panel does with the grants of the treasury: bring one to the portal, make one written by
 * hand follow it, go back, and read the amounts again. Whoever publishes one reads its words first,
 * since they were written for the books and may name people. Every write goes through
 * FollowedGrantsInterface, whose refusals are said in a notice.
 */
final class TreasuryGrantActions
{
    /** Where the dialog that links one keeps the grant chosen: while the server answers it, nothing is decided */
    private const string CHOICE = 'mountedActions.0.data.grant';

    public static function add(): Action
    {
        return Action::make('addFromTreasury')
            ->label(self::text('add.label'))
            ->icon('heroicon-o-arrow-down-on-square')
            ->color('gray')
            ->visible(static fn (): bool => GrantResource::canCreate() && self::mayBeOffered())
            ->modalHeading(self::text('add.label'))
            ->modalDescription(static fn (): string => self::text('add.description').' '.self::text('add.readers.'.self::audience()->value))
            ->modalSubmitActionLabel(self::text('add.submit'))
            ->modalWidth(Width::TwoExtraLarge)
            ->schema([
                self::choice()
                    ->afterStateUpdated(static function (Set $set, ?string $state): void {
                        $grant = self::offered($state);
                        self::fillReceived($set, $grant);

                        if ($grant instanceof ReceivedGrantDTO) {
                            $set('grantor', OneLineText::clean($grant->grantor, GrantRules::GRANTOR_MAX_LENGTH));
                            $set('purpose', self::purposeOf($grant));
                            $set('year', max(GrantRules::YEAR_MIN, min(GrantResource::latestYear(), (int) substr($grant->awardedOn, 0, 4))));
                        }
                    }),
                Callout::make(self::text('add.similar'))
                    ->description(static fn (Get $get): string => self::text('add.similar_description', ['grants' => implode(', ', self::similarTo($get('grant')))]))
                    ->warning()
                    ->visible(static fn (Get $get): bool => self::similarTo($get('grant')) !== []),
                self::amounts(),
                ...self::receivedFields(),
                ...array_map(
                    static fn ($field) => $field->visible(static fn (Get $get): bool => self::offered($get('grant')) instanceof ReceivedGrantDTO),
                    GrantResource::wordFields(),
                ),
                Checkbox::make('public')
                    ->label(self::text('add.public'))
                    ->visible(static fn (): bool => self::audience() === PortalAudience::Public)
                    ->accepted()
                    ->required(),
            ])
            ->action(static function (array $data, Action $action): void {
                self::run($action, static function (FollowedGrantsInterface $grants) use ($data): void {
                    $grants->add((string) $data['grant'], new GrantTextsDTO((string) $data['grantor'], (string) $data['purpose'], (int) $data['year']), self::receivedByHand($data));
                });
                Notification::make()->success()->title(self::text('add.done'))->body(self::text('add.done_description'))->send();
            });
    }

    public static function link(): Action
    {
        return Action::make('linkToTreasury')
            ->label(self::text('link.label'))
            ->icon('heroicon-o-link')
            ->authorize('update')
            ->visible(static fn (GrantModel $record): bool => ! $record->followsTreasury() && self::mayBeOffered())
            ->modalHeading(self::text('link.label'))
            ->modalDescription(static fn (GrantModel $record): string => self::text('link.description', ['purpose' => $record->purpose]))
            ->modalSubmitActionLabel(self::text('link.submit'))
            ->modalSubmitAction(static fn (Action $action): Action => $action
                ->livewireTarget('callMountedAction, '.self::CHOICE)
                ->extraAttributes(['wire:loading.attr' => 'disabled']))
            ->schema([
                self::choice()
                    ->afterStateUpdated(static function (Set $set, Get $get, ?string $state, GrantModel $record): void {
                        $grant = self::offered($state);
                        self::fillReceived($set, $grant, $record, $state);
                        $set('received_here', $record->received_cents);
                        $seen = self::ofGrant('received_treasury', $state);
                        // Chosen before in this dialog, it may say less than what was seen then. Not offered now, neither
                        // its figure nor its box are on the page, so nothing of it counts as seen
                        $set($seen, $grant instanceof ReceivedGrantDTO && is_int($get($seen)) ? max($get($seen), $grant->receivedCents) : $grant?->receivedCents);
                    }),
                self::amounts(),
                Group::make(static fn (Get $get): array => [
                    ...self::receivedFields(
                        // The dialog is drawn again with what the treasury says by now. Only a higher figure counts as
                        // seen: a click on the button may have come before a lower one was drawn
                        static function (Set $set, Get $get): void {
                            $seen = self::ofGrant('received_treasury', $get('grant'));

                            if (is_int($get($seen))) {
                                $set($seen, max($get($seen), (int) self::offered($get('grant'))?->receivedCents));
                            }
                        },
                        $get('grant'),
                    ),
                    Hidden::make(self::ofGrant('received_treasury', $get('grant'))),
                ])->key('received'),
                Hidden::make('received_here'),
            ])
            ->action(static function (GrantModel $record, array $data, Action $action): void {
                self::run($action, static function (FollowedGrantsInterface $grants) use ($record, $data): void {
                    $grants->link($record->id, (string) $data['grant'], new ReceivedSeenDTO($data['received_here'] ?? null, $data[self::ofGrant('received_treasury', $data['grant'])] ?? null), self::receivedByHand($data, $data['grant']));
                });
                Notification::make()->success()->title(self::text('link.done'))->send();
            });
    }

    public static function unlink(): Action
    {
        return Action::make('unlinkFromTreasury')
            ->label(self::text('unlink.label'))
            ->icon('heroicon-o-link-slash')
            ->authorize('update')
            ->visible(static fn (GrantModel $record): bool => $record->followsTreasury())
            ->requiresConfirmation()
            ->modalHeading(self::text('unlink.label'))
            ->modalDescription(static fn (GrantModel $record): string => self::text($record->source_withdrawn_at === null ? 'unlink.description' : 'unlink.description_withdrawn'))
            ->schema([Hidden::make('withdrawn_seen')->default(static fn (GrantModel $record): bool => $record->source_withdrawn_at !== null)])
            ->action(static function (GrantModel $record, array $data, Action $action): void {
                self::run($action, static function (FollowedGrantsInterface $grants) use ($record, $data): void {
                    $grants->unlink($record->id, ($data['withdrawn_seen'] ?? false) === true);
                });
                Notification::make()->success()->title(self::text('unlink.done'))->send();
            });
    }

    public static function refresh(): Action
    {
        return Action::make('refreshFromTreasury')
            ->label(self::text('refresh.label'))
            ->icon('heroicon-o-arrow-path')
            ->color('gray')
            ->visible(static fn (): bool => GrantResource::canViewAny() && app(FollowedGrantsInterface::class)->anyFollowed())
            ->action(static function (): void {
                $refresh = app(FollowedGrantsInterface::class)->refresh();

                if ($refresh->outcome === ReceivedGrantsOutcome::Read) {
                    Notification::make()->success()->title(self::text('refresh.done'))->body(self::choiceText('refresh.changed', $refresh->changed))->send();
                } else {
                    self::sayUnread();
                }
            });
    }

    public static function sayUnread(): void
    {
        Notification::make()->warning()->title(self::text('unread.heading'))->body(self::text('unread.description'))->send();
    }

    /**
     * Above the list, while some grants follow a treasury that does not answer
     */
    public static function unreadWarning(): Callout
    {
        return Callout::make(self::text('unread.heading'))
            ->description(self::text('unread.description'))
            ->warning()
            ->visible(static fn (): bool => app(FollowedGrantsInterface::class)->anyFollowed()
                && app(FollowedGrantsInterface::class)->offers()->outcome !== ReceivedGrantsOutcome::Read);
    }

    /**
     * How a grant stands with the treasury, under its purpose in the list; nothing when it is written by hand
     */
    public static function standing(GrantModel $record): ?string
    {
        return match (true) {
            ! $record->followsTreasury() => null,
            $record->source_withdrawn_at !== null => self::text('standing.withdrawn'),
            $record->amountsAsOf() !== null => self::text($record->received_by_hand ? 'standing.as_of_but_received' : 'standing.as_of', ['day' => implode('/', array_reverse(explode('-', $record->amountsAsOf())))]),
            $record->received_by_hand => self::text('standing.received_by_hand'),
            default => self::text('standing.follows'),
        };
    }

    private static function choice(): Select
    {
        return Select::make('grant')
            ->label(self::text('choice.label'))
            ->helperText(static fn (): ?string => match (true) {
                app(FollowedGrantsInterface::class)->offers()->outcome !== ReceivedGrantsOutcome::Read => self::text('choice.unread'),
                self::options() === [] => self::text('choice.none'),
                default => null,
            })
            ->options(self::options(...))
            // Each module has the ids it likes: one of digits alone is still text
            ->stateCast(new OptionStateCast(shouldCastToInteger: false))
            ->native(false)
            ->searchable()
            ->live()
            ->required();
    }

    /**
     * The amounts that come with the one chosen: seen before saving, never typed
     */
    private static function amounts(): Text
    {
        return Text::make(static function (Get $get): string {
            $grant = self::offered($get('grant'));

            return $grant instanceof ReceivedGrantDTO ? self::text('choice.amounts', [
                'awarded' => self::money($grant->awardedCents),
                'received' => self::money($grant->receivedCents),
                'returned' => self::money($grant->returnedCents),
            ]) : '';
        })->visible(static fn (Get $get): bool => self::offered($get('grant')) instanceof ReceivedGrantDTO);
    }

    /**
     * What was received, when the treasury may not know it: it counts what came in before it was used only
     * if somebody said it there, and the portal would say that a grant was not received
     *
     * @param  Closure|null  $onByHand  what else to do when the box is ticked or unticked
     * @param  mixed  $chosen  the grant the fields are of alone, when what is written of one says nothing of another
     * @return list<Component>
     */
    private static function receivedFields(?Closure $onByHand = null, mixed $chosen = null): array
    {
        $byHand = self::ofGrant('received_by_hand', $chosen);

        return [
            Callout::make(self::text('received.heading'))
                ->description(static fn (Get $get, ?GrantModel $record): ?string => self::receivedDoubt(self::offered($get('grant')), $record))
                ->warning()
                ->visible(static fn (Get $get, ?GrantModel $record): bool => self::receivedDoubt(self::offered($get('grant')), $record) !== null),
            GrantResource::receivedByHandField($byHand)
                ->afterStateUpdated($onByHand)
                ->extraInputAttributes($chosen === null ? [] : ['wire:loading.attr' => 'disabled', 'wire:target' => self::CHOICE])
                ->visible(static fn (Get $get): bool => self::offered($get('grant')) instanceof ReceivedGrantDTO),
            GrantResource::receivedField(self::ofGrant('received_cents', $chosen))
                ->helperText((string) __('transparency::messages.grants.helpers.received_by_hand'))
                ->rules([static fn (Get $get): Closure => GrantResource::notAboveAwarded(self::offered($get('grant'))?->awardedCents)])
                ->visible(static fn (Get $get): bool => $get($byHand) === true && self::offered($get('grant')) instanceof ReceivedGrantDTO),
        ];
    }

    /**
     * What somebody wrote is kept unless they say otherwise when the treasury says less
     */
    private static function fillReceived(Set $set, ?ReceivedGrantDTO $grant, ?GrantModel $record = null, ?string $chosen = null): void
    {
        $keeps = $grant instanceof ReceivedGrantDTO && self::saysLess($grant, $record);
        $set(self::ofGrant('received_by_hand', $chosen), $keeps);
        $set(self::ofGrant('received_cents', $chosen), $keeps ? Euros::ofCents((int) $record?->received_cents)->toFormText() : null);
    }

    private static function receivedDoubt(?ReceivedGrantDTO $grant, ?GrantModel $record): ?string
    {
        return match (true) {
            ! $grant instanceof ReceivedGrantDTO => null,
            self::saysLess($grant, $record) => self::text('received.less', [
                'written' => self::money((int) $record?->received_cents),
                'received' => self::money($grant->receivedCents),
            ]),
            $grant->receivedCents === 0 => self::text('received.none'),
            default => null,
        };
    }

    private static function saysLess(ReceivedGrantDTO $grant, ?GrantModel $record): bool
    {
        return $record?->received_cents > $grant->receivedCents;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function receivedByHand(array $data, mixed $chosen = null): ?ReceivedByHandDTO
    {
        return ($data[self::ofGrant('received_by_hand', $chosen)] ?? false) === true ? new ReceivedByHandDTO($data[self::ofGrant('received_cents', $chosen)] ?? null) : null;
    }

    /**
     * The name of a field that is of one grant alone. What is done with the one on the page before the one
     * just chosen is drawn stays with the one it was drawn for, whenever it gets here.
     */
    private static function ofGrant(string $field, mixed $chosen): string
    {
        return is_string($chosen) ? $field.'_'.hash('xxh128', $chosen) : $field;
    }

    /**
     * @return array<string, string>
     */
    private static function options(): array
    {
        $options = [];
        foreach (app(FollowedGrantsInterface::class)->offers()->grants as $grant) {
            $options[$grant->id] = $grant->grantor.' · '.$grant->reference.' · '.self::money($grant->awardedCents);
        }

        return $options;
    }

    /**
     * What it is for, or the call it is of when the treasury does not say it or says more than fits
     */
    private static function purposeOf(ReceivedGrantDTO $grant): string
    {
        $fits = $grant->purpose !== null && mb_strlen($grant->purpose) <= GrantRules::PURPOSE_MAX_LENGTH;

        return OneLineText::clean($fits ? $grant->purpose : $grant->reference, GrantRules::PURPOSE_MAX_LENGTH);
    }

    private static function offered(mixed $grantId): ?ReceivedGrantDTO
    {
        return is_string($grantId) ? app(FollowedGrantsInterface::class)->offers()->find($grantId) : null;
    }

    /**
     * @return list<string>
     */
    private static function similarTo(mixed $grantId): array
    {
        return is_string($grantId) ? app(FollowedGrantsInterface::class)->similarTo($grantId) : [];
    }

    /**
     * Whether some module keeps grants, or may: one that does not answer now says so in the dialog
     */
    private static function mayBeOffered(): bool
    {
        return app(FollowedGrantsInterface::class)->offers()->outcome !== ReceivedGrantsOutcome::NotOffered;
    }

    private static function audience(): PortalAudience
    {
        return app(PortalSettingsInterface::class)->audienceOf(PortalBlock::Grants);
    }

    /**
     * @param  Closure(FollowedGrantsInterface): void  $do
     */
    private static function run(Action $action, Closure $do): void
    {
        try {
            $do(app(FollowedGrantsInterface::class));
        } catch (GrantFollowRefusedException $exception) {
            Notification::make()->danger()->title($exception->userMessage())->send();
            $action->halt();
        }
    }

    private static function money(int $cents): string
    {
        return Euros::ofCents($cents)->toDisplayText(app()->getLocale());
    }

    private static function choiceText(string $key, int $count): string
    {
        return trans_choice('transparency::messages.grants.treasury.'.$key, $count, ['count' => $count]);
    }

    /**
     * @param  array<string, string>  $replace
     */
    private static function text(string $key, array $replace = []): string
    {
        return (string) __('transparency::messages.grants.treasury.'.$key, $replace);
    }
}
