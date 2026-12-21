<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Pages;

use App\Filament\Clusters\SettingsCluster;
use App\Filament\Concerns\ChecksPermissions;
use App\Filament\Concerns\SafeModuleNavigation;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\ValueObjects\Introduction;

/**
 * «Sistema → Configuración → Transparencia»: the portal's settings, behind the module's own
 * permission (never `modules.configure`). In this release, the introduction shown at the top of
 * `/transparencia`, written as plain text: paragraphs and links, never HTML.
 *
 * @property Schema $form
 */
final class TransparencySettings extends Page implements HasForms
{
    use ChecksPermissions;
    use InteractsWithForms;
    use SafeModuleNavigation;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static ?string $cluster = SettingsCluster::class;

    // After «Torneos» (180), the last module slot
    protected static ?int $navigationSort = 185;

    protected static ?string $slug = 'transparencia';

    protected string $view = 'filament.pages.simple-settings';

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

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

        $this->form->fill(['introduction' => $settings->introduction()->text]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('transparency::messages.settings.sections.portal'))
                    ->description(__('transparency::messages.settings.sections.portal_description'))
                    ->schema([
                        Textarea::make('introduction')
                            ->label(__('transparency::messages.settings.fields.introduction'))
                            ->helperText(__('transparency::messages.settings.helpers.introduction'))
                            ->rows(8)
                            ->maxLength(Introduction::MAX_LENGTH),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(PortalSettingsInterface $settings): void
    {
        // Livewire methods can be called without the page's button
        abort_unless(self::canAccess(), 403);

        $state = $this->form->getState();
        $introduction = $state['introduction'] ?? null;
        $settings->saveIntroduction(is_string($introduction) ? $introduction : null);

        // What was kept, so the form shows the text as the portal will
        $this->form->fill(['introduction' => $settings->introduction()->text]);

        Notification::make()
            ->title(__('transparency::messages.settings.saved'))
            ->success()
            ->send();
    }

    /**
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label(__('common.save'))
                ->submit('save'),
        ];
    }
}
