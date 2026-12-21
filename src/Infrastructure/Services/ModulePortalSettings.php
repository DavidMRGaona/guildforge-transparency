<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\Modules\Services\ModuleManagerServiceInterface;
use App\Application\Modules\Services\ModuleSettingsStoreInterface;
use App\Domain\Modules\ValueObjects\ModuleName;
use DateTimeImmutable;
use DateTimeZone;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\ValueObjects\AssociationDetails;
use Modules\Transparency\Domain\ValueObjects\Introduction;

/**
 * Reads the effective settings the core publishes as `config('modules.settings.transparency')`
 * (saved values over the shipped defaults) and writes them through the core's module manager,
 * which also refreshes that config for the rest of the request.
 */
final readonly class ModulePortalSettings implements PortalSettingsInterface
{
    public const string MODULE = 'transparency';

    private const string INTRODUCTION = 'introduction';

    /** Instants in UTC, ISO 8601 */
    private const string INTRODUCTION_CHANGED_AT = 'introduction_changed_at';

    private const string ASSOCIATION_CHANGED_AT = 'association_changed_at';

    public function __construct(
        private ModuleManagerServiceInterface $modules,
        private ModuleSettingsStoreInterface $store,
    ) {}

    public function shows(PortalBlock $block): bool
    {
        return ($this->all()[$block->settingKey()] ?? null) !== false;
    }

    public function introduction(): Introduction
    {
        return $this->introductionIn($this->all());
    }

    public function introductionChangedAt(): ?DateTimeImmutable
    {
        return $this->instant(self::INTRODUCTION_CHANGED_AT);
    }

    public function association(): AssociationDetails
    {
        return AssociationDetails::fromSettings($this->all());
    }

    public function associationChangedAt(): ?DateTimeImmutable
    {
        return $this->instant(self::ASSOCIATION_CHANGED_AT);
    }

    public function save(PortalSettingsDTO $settings): void
    {
        // The store replaces the whole row, so the other settings go back as they are. Read
        // strictly: the published config holds only the defaults when the row could not be read,
        // and writing those back would erase what the site saved
        $row = $this->store->current(self::MODULE, dirname(__DIR__, 3));
        $now = now('UTC')->format(DATE_ATOM);

        $introduction = Introduction::fromInput($settings->introduction);
        if ($introduction->text !== $this->introductionIn($row)->text) {
            $row[self::INTRODUCTION_CHANGED_AT] = $now;
        }

        $association = AssociationDetails::fromInput($settings->foundedOn, $settings->scope, $settings->purposes, $settings->boardPay);
        if ($association->toSettings() !== AssociationDetails::fromSettings($row)->toSettings()) {
            $row[self::ASSOCIATION_CHANGED_AT] = $now;
        }

        foreach (PortalBlock::cases() as $block) {
            $row[$block->settingKey()] = ! in_array($block, $settings->hidden, true);
        }

        $this->modules->updateSettings(new ModuleName(self::MODULE), [
            ...$row,
            ...$association->toSettings(),
            self::INTRODUCTION => $introduction->text,
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $settings
     */
    private function introductionIn(array $settings): Introduction
    {
        $text = $settings[self::INTRODUCTION] ?? null;

        return Introduction::fromInput(is_string($text) ? $text : null);
    }

    private function instant(string $key): ?DateTimeImmutable
    {
        $value = $this->all()[$key] ?? null;
        $instant = is_string($value) ? DateTimeImmutable::createFromFormat(DATE_ATOM, $value) : false;

        return $instant === false ? null : $instant->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function all(): array
    {
        $settings = config('modules.settings.'.self::MODULE);

        return is_array($settings) ? $settings : [];
    }
}
