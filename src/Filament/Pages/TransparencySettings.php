<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Pages;

use App\Application\Navigation\Services\MenuItemHrefResolverInterface;
use App\Application\Navigation\Services\MenuServiceInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Navigation\Entities\MenuItem;
use App\Domain\Navigation\Enums\MenuVisibility;
use App\Domain\Navigation\Repositories\MenuItemRepositoryInterface;
use App\Domain\Navigation\ValueObjects\MenuItemId;
use App\Filament\Clusters\SettingsCluster;
use App\Filament\Concerns\ChecksPermissions;
use App\Filament\Concerns\HasKnowledgeGuideAction;
use App\Filament\Concerns\SafeModuleNavigation;
use App\Filament\Pages\Settings\LegalPagesSettings;
use App\Filament\Resources\MenuItemResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\DTOs\LegalFactDTO;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\AssociationFactsInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\BoardPay;
use Modules\Transparency\Domain\Enums\PortalAudience;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Exceptions\PortalSettingsChangedMeanwhileException;
use Modules\Transparency\Domain\Exceptions\PortalSettingsUnavailableException;
use Modules\Transparency\Domain\ValueObjects\AssociationDetails;
use Modules\Transparency\Domain\ValueObjects\Introduction;
use Modules\Transparency\Filament\Support\VisibleTextRule;
use Throwable;

/**
 * «Sistema → Configuración → Transparencia»: the portal's settings, behind the module's own
 * permission (never `modules.configure`): who sees each block of `/transparencia`, whether search
 * engines may list what is public, whether members may propose items for the agenda, its introduction
 * and what is written about the association. Texts are plain, never HTML. What the site's legal texts
 * already say about the association is shown read-only, with where to change it.
 *
 * @property Schema $form
 */
final class TransparencySettings extends Page implements HasForms
{
    use ChecksPermissions;
    use HasKnowledgeGuideAction;
    use InteractsWithForms;
    use SafeModuleNavigation;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static ?string $cluster = SettingsCluster::class;

    // After «Torneos» (180), the last module slot
    protected static ?int $navigationSort = 185;

    protected static ?string $slug = 'transparencia';

    protected string $view = 'filament.pages.simple-settings';

    /** The route of the menu link the module's seeder adds; seeders are not loaded outside the console */
    private const string PORTAL_ROUTE = 'transparency.index';

    /** Box that has to be ticked to make the board public; never saved */
    private const string BOARD_CONFIRMATION = 'board_names_go_public';

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

    /** The stored settings could not be read: nothing is shown nor saved over them */
    #[Locked]
    public bool $unreadable = false;

    /**
     * The settings as read when the form was filled: only what the person changed from these is
     * saved, and only while they are still stored so.
     *
     * @var array<string, bool|string|null>
     */
    #[Locked]
    public array $loaded = [];

    /** Id of the notice that nothing was saved, while it may still be on screen */
    #[Locked]
    public ?string $notSavedNotice = null;

    public static function getNavigationLabel(): string
    {
        return __('transparency::messages.settings.navigation');
    }

    public function getTitle(): string
    {
        return __('transparency::messages.settings.title');
    }

    public static function canAccess(): bool
    {
        // Granted in the role editor; administrators hold every permission
        return self::userCan(TransparencyPermissions::MANAGE);
    }

    public function mount(PortalSettingsInterface $settings): void
    {
        abort_unless(self::canAccess(), 403);

        $this->load($settings);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Callout::make(__('transparency::messages.settings.unreadable.heading'))
                    ->description(__('transparency::messages.settings.unreadable.description'))
                    ->danger()
                    ->visible(fn (): bool => $this->unreadable),

                Callout::make(__('transparency::messages.settings.menu.heading'))
                    ->description(fn (): string => $this->menuAdvice())
                    ->warning()
                    ->actions($this->menuActions())
                    ->visible(fn (): bool => $this->hasPublicPart($this->loaded) && $this->noVisitorSeesTheLink()),

                Section::make(__('transparency::messages.settings.sections.blocks'))
                    ->visible(fn (): bool => ! $this->unreadable)
                    ->description(__('transparency::messages.settings.sections.blocks_description'))
                    ->schema([
                        ...array_map($this->audienceField(...), PortalBlock::cases()),
                        Toggle::make(PortalSettingsDTO::SEARCH_ENGINES)
                            ->label(__('transparency::messages.settings.fields.search_engines'))
                            ->helperText(__('transparency::messages.settings.helpers.search_engines'))
                            ->columnSpanFull(),
                    ])
                    ->columns(['xl' => 2]),

                Section::make(__('transparency::messages.settings.sections.proposals'))
                    ->visible(fn (): bool => ! $this->unreadable)
                    ->description(__('transparency::messages.settings.sections.proposals_description'))
                    ->schema([
                        Toggle::make(PortalSettingsDTO::TAKE_PROPOSALS)
                            ->label(__('transparency::messages.settings.fields.take_proposals'))
                            ->helperText(__('transparency::messages.settings.helpers.take_proposals')),
                    ]),

                Section::make(__('transparency::messages.settings.sections.portal'))
                    ->visible(fn (): bool => ! $this->unreadable)
                    ->description(__('transparency::messages.settings.sections.portal_description'))
                    ->schema([
                        Textarea::make('introduction')
                            ->label(__('transparency::messages.settings.fields.introduction'))
                            ->helperText(__('transparency::messages.settings.helpers.introduction'))
                            ->rows(8)
                            ->maxLength(Introduction::MAX_LENGTH)
                            ->rules([new VisibleTextRule]),
                    ]),

                Section::make(__('transparency::messages.settings.sections.association'))
                    ->visible(fn (): bool => ! $this->unreadable)
                    ->description(__('transparency::messages.settings.sections.association_description'))
                    ->schema([
                        Section::make(__('transparency::messages.settings.legal.title'))
                            ->description(__('transparency::messages.settings.legal.where'))
                            ->secondary()
                            ->schema(array_map($this->legalFact(...), app(AssociationFactsInterface::class)->legalFacts()))
                            ->footerActions([
                                Action::make('legalTexts')
                                    ->label(__('transparency::messages.settings.legal.open'))
                                    ->icon('heroicon-o-arrow-top-right-on-square')
                                    ->color('gray')
                                    ->url(static fn (): string => LegalPagesSettings::getUrl())
                                    ->visible(static fn (): bool => LegalPagesSettings::canAccess()),
                            ])
                            ->columns(['md' => 2])
                            ->columnSpanFull(),

                        DatePicker::make(AssociationDetails::FOUNDED_ON)
                            ->label(__('transparency::messages.settings.fields.founded_on'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->maxDate(static fn (): string => app(TimezoneServiceInterface::class)->today()->format('Y-m-d')),
                        TextInput::make(AssociationDetails::SCOPE)
                            ->label(__('transparency::messages.settings.fields.scope'))
                            ->helperText(__('transparency::messages.settings.helpers.scope'))
                            ->maxLength(AssociationDetails::SCOPE_MAX_LENGTH)
                            ->rules([new VisibleTextRule]),
                        Textarea::make(AssociationDetails::PURPOSES)
                            ->label(__('transparency::messages.settings.fields.purposes'))
                            ->helperText(__('transparency::messages.settings.helpers.purposes'))
                            ->rows(5)
                            ->maxLength(AssociationDetails::PURPOSES_MAX_LENGTH)
                            ->rules([new VisibleTextRule])
                            ->columnSpanFull(),
                        Select::make(AssociationDetails::BOARD_PAY)
                            ->label(__('transparency::messages.settings.fields.board_pay'))
                            ->helperText(__('transparency::messages.settings.helpers.board_pay'))
                            ->options(BoardPay::options())
                            ->placeholder(__('transparency::messages.settings.board_pay.unsaid'))
                            ->native(false),
                    ])
                    ->columns(['md' => 2]),
            ])
            ->statePath('data');
    }

    public function save(PortalSettingsInterface $settings): void
    {
        // Livewire methods can be called without the page's button
        abort_unless(self::canAccess(), 403);
        $this->withdrawNotSavedNotice();

        if ($this->unreadable) {
            $this->notifyUnreadable();

            return;
        }

        $read = PortalSettingsDTO::fromSettings($this->loaded);
        // Only what the page opened with: a setting that came with a later version of the module is
        // not in it, and its field would read as switched off without anybody having touched it
        $wanted = PortalSettingsDTO::fromSettings([...$this->loaded, ...array_intersect_key($this->form->getState(), $this->loaded)]);

        try {
            $changed = $settings->save($wanted, $read);
        } catch (PortalSettingsChangedMeanwhileException $exception) {
            // What is stored now of those settings, and the rest as it was being written
            $this->load($settings, array_diff_assoc(
                array_diff_key($wanted->toSettings(), array_flip($exception->keys)),
                $read->toSettings(),
            ));

            Notification::make()
                ->title(__('transparency::messages.settings.changed_meanwhile', ['fields' => $this->labels($exception->keys)]))
                ->warning()
                ->persistent()
                ->send();

            return;
        } catch (PortalSettingsUnavailableException) {
            $this->notifyUnreadable();

            return;
        }

        $firstPublicPart = $changed && ! $this->hasPublicPart($this->loaded);

        // What was kept, so the form shows the texts as the portal will
        $this->load($settings);

        $notification = Notification::make();
        $changed
            ? $notification->title(__('transparency::messages.settings.saved'))->success()
            : $notification->title(__('transparency::messages.settings.nothing_to_save'))->info();
        $notification->send();

        if ($firstPublicPart && $this->hasPublicPart($this->loaded) && $this->noVisitorSeesTheLink()) {
            Notification::make()
                ->title(__('transparency::messages.settings.menu.heading'))
                ->body($this->menuAdvice())
                ->warning()
                ->persistent()
                ->actions($this->menuActions())
                ->send();
        }
    }

    /**
     * Said also apart from the fields: far down the page the error by one is easy to miss, and nothing
     * of the rest was kept either. Each one has its own id: under the same one the browser would keep
     * the notice it had, with what was left of its time.
     */
    protected function onValidationError(ValidationException $exception): void
    {
        parent::onValidationError($exception);

        // Filament reports the same failure twice: InteractsWithForms wraps what the page already does.
        // Saving starts by withdrawing the last notice, so one there now is of this same failure
        if ($this->notSavedNotice !== null) {
            return;
        }

        $keys = array_map(static function (int|string $path): string {
            $key = Str::after((string) $path, 'data.');

            return $key === self::BOARD_CONFIRMATION ? PortalBlock::Board->settingKey() : $key;
        }, array_keys($exception->errors()));

        $notification = Notification::make()
            ->title(__('transparency::messages.settings.not_saved.heading'))
            ->body(__('transparency::messages.settings.not_saved.description', ['fields' => $this->labels(array_values(array_unique($keys)))]))
            ->danger()
            ->seconds(15)
            ->send();
        $this->notSavedNotice = $notification->getId();
    }

    /** Whatever comes of saving again, the notice of the last time is no longer true */
    private function withdrawNotSavedNotice(): void
    {
        if ($this->notSavedNotice !== null) {
            $this->dispatch('close-notification', id: $this->notSavedNotice);
            $this->notSavedNotice = null;
        }
    }

    /**
     * Who sees a block, with only the audiences it admits. Making the board public also asks to
     * tick a box: names of people go out to the internet.
     */
    private function audienceField(PortalBlock $block): ToggleButtons|Group
    {
        $audiences = array_filter(PortalAudience::cases(), $block->admits(...));
        $helper = 'transparency::messages.settings.block_helpers.'.$block->value;
        $field = ToggleButtons::make($block->settingKey())
            ->label($block->label())
            ->helperText(Lang::has($helper) ? (string) __($helper) : null)
            ->options(array_combine(
                array_column($audiences, 'value'),
                array_map(static fn (PortalAudience $audience): string => $audience->label(), $audiences),
            ))
            ->colors([
                PortalAudience::Hidden->value => 'gray',
                PortalAudience::Members->value => 'primary',
                PortalAudience::Public->value => 'info',
            ])
            // Pressing the chosen one again leaves none. A page opened before the block existed does
            // not know it, and what it does not know it does not save
            ->required(fn (): bool => array_key_exists($block->settingKey(), $this->loaded))
            ->markAsRequired(false)
            ->grouped();

        if ($block !== PortalBlock::Board) {
            return $field;
        }

        return Group::make([
            $field->live(),
            Checkbox::make(self::BOARD_CONFIRMATION)
                ->label(__('transparency::messages.settings.fields.board_names'))
                ->validationMessages(['accepted' => __('transparency::messages.settings.board_names_required')])
                ->accepted()
                ->visible(fn (Get $get): bool => PortalBlock::Board->audienceIn([PortalBlock::Board->settingKey() => $get(PortalBlock::Board->settingKey())]) === PortalAudience::Public
                    && PortalBlock::Board->audienceIn($this->loaded) !== PortalAudience::Public),
        ]);
    }

    /**
     * Fills the form with what is stored, and with what the person had written and not saved.
     *
     * @param  array<string, bool|string|null>  $unsaved
     */
    private function load(PortalSettingsInterface $settings, array $unsaved = []): void
    {
        try {
            $this->loaded = $settings->current()->toSettings();
            $this->unreadable = false;
        } catch (PortalSettingsUnavailableException) {
            $this->loaded = [];
            $this->unreadable = true;
        }

        $values = [...$this->loaded, ...$unsaved];

        foreach (PortalBlock::cases() as $block) {
            if (array_key_exists($block->settingKey(), $values)) {
                $values[$block->settingKey()] = $block->audienceIn($values)->value;
            }
        }

        $this->form->fill($values);
    }

    /**
     * @param  array<string, bool|string|null>  $settings
     */
    private function hasPublicPart(array $settings): bool
    {
        return PortalSettingsDTO::fromSettings($settings)->public !== [];
    }

    /**
     * Whether the site's menus lead to the portal and a visitor sees none of those links. It is only
     * advice: a menu that cannot be read, or without a link to the portal, gives none.
     */
    private function noVisitorSeesTheLink(): bool
    {
        try {
            $items = [];

            foreach (app(MenuItemRepositoryInterface::class)->allActive() as $item) {
                $items[$item->id()->value] = $item;
            }

            $links = array_filter($items, $this->leadsToThePortal(...));

            return $links !== [] && ! array_any($links, fn (MenuItem $link): bool => $this->isSeenByAVisitor($link, $items));
        } catch (Throwable $exception) {
            Log::warning('Transparency settings: the menu could not be read', ['exception' => $exception::class]);

            return false;
        }
    }

    private function leadsToThePortal(MenuItem $item): bool
    {
        $address = rtrim((string) app(MenuItemHrefResolverInterface::class)->resolve($item), '/');

        return in_array($address, [route(self::PORTAL_ROUTE), route(self::PORTAL_ROUTE, absolute: false)], true);
    }

    /**
     * A link inside another is seen only with it.
     *
     * @param  array<string, MenuItem>  $active  by id
     */
    private function isSeenByAVisitor(MenuItem $link, array $active): bool
    {
        $visibility = $link->visibility();

        if (! $visibility instanceof MenuVisibility || ! app(MenuServiceInterface::class)->userCanSeeItem(null, $visibility->value, $link->permissions())) {
            return false;
        }

        $parentId = $link->parentId();

        // Menus have two levels: a parent has none of its own
        return ! $parentId instanceof MenuItemId
            || (isset($active[$parentId->value]) && $this->isSeenByAVisitor($active[$parentId->value], []));
    }

    private function menuAdvice(): string
    {
        return (string) __(MenuItemResource::canAccess()
            ? 'transparency::messages.settings.menu.description'
            : 'transparency::messages.settings.menu.description_ask');
    }

    /**
     * The way to the menu, only for whoever can open it. Decided here and not with `visible()`: a
     * notification travels through the session, which does not keep it.
     *
     * @return list<Action>
     */
    private function menuActions(): array
    {
        return MenuItemResource::canAccess()
            ? [Action::make('openTheMenu')->label(__('transparency::messages.settings.menu.open'))->url(MenuItemResource::getUrl())]
            : [];
    }

    private function notifyUnreadable(): void
    {
        Notification::make()
            ->title(__('transparency::messages.settings.unreadable.heading'))
            ->body(__('transparency::messages.settings.unreadable.description'))
            ->danger()
            ->send();
    }

    /**
     * @param  list<string>  $keys
     */
    private function labels(array $keys): string
    {
        $labels = [
            'introduction' => __('transparency::messages.settings.fields.introduction'),
            PortalSettingsDTO::TAKE_PROPOSALS => __('transparency::messages.settings.fields.take_proposals'),
            PortalSettingsDTO::SEARCH_ENGINES => __('transparency::messages.settings.fields.search_engines'),
        ];

        foreach (PortalBlock::cases() as $block) {
            $labels[$block->settingKey()] = $block->label();
        }

        return implode(', ', array_map(static fn (string $key): string => (string) __('transparency::messages.settings.quoted', [
            'text' => $labels[$key] ?? __('transparency::messages.settings.fields.'.substr($key, strlen('association_'))),
        ]), $keys));
    }

    private function legalFact(LegalFactDTO $legal): TextEntry
    {
        return TextEntry::make('legal_'.$legal->fact->value)
            ->label($legal->fact->label())
            ->state($legal->isEmpty() ? null : $legal->value)
            ->placeholder(__('transparency::messages.settings.legal.empty'))
            ->helperText($legal->isExample() ? (string) __('transparency::messages.settings.legal.example') : null);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([$this->knowledgeGuideAction('transparency.panel.settings')]);
    }

    /**
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return $this->unreadable ? [] : [
            Action::make('save')
                ->label(__('common.save'))
                ->submit('save'),
        ];
    }
}
