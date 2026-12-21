<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\Modules\Services\ModuleManagerServiceInterface;
use App\Domain\Modules\ValueObjects\ModuleName;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\ValueObjects\Introduction;

/**
 * Reads the effective settings the core publishes as `config('modules.settings.transparency')`
 * (saved values over the shipped defaults) and writes them through the core's module manager,
 * which also refreshes that config for the rest of the request.
 */
final readonly class ModulePortalSettings implements PortalSettingsInterface
{
    public const string MODULE = 'transparency';

    public function __construct(private ModuleManagerServiceInterface $modules) {}

    public function introduction(): Introduction
    {
        $text = $this->all()['introduction'] ?? null;

        return Introduction::fromInput(is_string($text) ? $text : null);
    }

    public function saveIntroduction(?string $text): void
    {
        // The store replaces the whole row: the other settings go back as they are
        $this->modules->updateSettings(new ModuleName(self::MODULE), [
            ...$this->all(),
            'introduction' => Introduction::fromInput($text)->text,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function all(): array
    {
        $settings = config('modules.settings.'.self::MODULE);

        return is_array($settings) ? $settings : [];
    }
}
