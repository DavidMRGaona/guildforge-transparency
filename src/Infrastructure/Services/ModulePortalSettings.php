<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use App\Application\Modules\Services\ModuleManagerServiceInterface;
use App\Application\Modules\Services\ModuleSettingsStoreInterface;
use App\Domain\Modules\ValueObjects\ModuleName;
use App\Infrastructure\Persistence\Eloquent\Models\SettingModel;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\PortalAudience;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Exceptions\PortalSettingsChangedMeanwhileException;
use Modules\Transparency\Domain\Exceptions\PortalSettingsUnavailableException;
use Modules\Transparency\Domain\ValueObjects\AssociationDetails;
use Modules\Transparency\Domain\ValueObjects\Introduction;
use Modules\Transparency\Infrastructure\Search\PortalBlockSearchSource;
use Modules\Transparency\Infrastructure\Search\RefreshAssemblySearchDocuments;
use Modules\Transparency\Infrastructure\Search\RefreshDocumentSearchDocuments;
use Modules\Transparency\Infrastructure\Search\RefreshPortalBlockSearchDocuments;
use Modules\Transparency\Infrastructure\Search\RefreshRuleSearchDocuments;
use Throwable;

/**
 * Reads the effective settings the core publishes as `config('modules.settings.transparency')`
 * (saved values over the shipped defaults) and writes them through the core's module manager,
 * which also refreshes that config for the rest of the request. What a form opens with and what a
 * save compares are read from the table.
 */
final readonly class ModulePortalSettings implements PortalSettingsInterface
{
    public const string MODULE = 'transparency';

    private const string ROW = 'module_settings:'.self::MODULE;

    /** Instants in UTC, ISO 8601 */
    private const string INTRODUCTION_CHANGED_AT = 'introduction_changed_at';

    private const string ASSOCIATION_CHANGED_AT = 'association_changed_at';

    public function __construct(
        private ModuleManagerServiceInterface $modules,
        private ModuleSettingsStoreInterface $store,
    ) {}

    public function audienceOf(PortalBlock $block): PortalAudience
    {
        return $block->audienceIn($this->all());
    }

    public function letsSearchEnginesIn(): bool
    {
        return ($this->all()[PortalSettingsDTO::SEARCH_ENGINES] ?? null) === true;
    }

    public function shows(PortalBlock $block): bool
    {
        return $this->audienceOf($block) !== PortalAudience::Hidden;
    }

    public function takesAgendaProposals(): bool
    {
        return ($this->all()[PortalSettingsDTO::TAKE_PROPOSALS] ?? null) === true;
    }

    public function introduction(): Introduction
    {
        $text = $this->all()[Introduction::KEY] ?? null;

        return Introduction::fromInput(is_string($text) ? $text : null);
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

    public function current(): PortalSettingsDTO
    {
        return PortalSettingsDTO::fromSettings($this->stored(SettingModel::query()));
    }

    public function save(PortalSettingsDTO $settings, ?PortalSettingsDTO $read = null): bool
    {
        $wanted = $settings->toSettings();
        $expected = $read?->toSettings();

        if ($expected !== null) {
            $wanted = $this->changes($wanted, $expected);
        }

        return $wanted !== [] && DB::transaction(function () use ($wanted, $expected): bool {
            $row = $this->storedForUpdate();
            $current = PortalSettingsDTO::fromSettings($row)->toSettings();
            $changes = $this->changes($wanted, $current);

            // Somebody else already saved the same value: nothing to refuse, nothing to write
            $conflicts = $expected === null ? [] : array_keys(array_filter(
                $changes,
                static fn (string $key): bool => $current[$key] !== $expected[$key],
                ARRAY_FILTER_USE_KEY,
            ));

            if ($conflicts !== []) {
                throw new PortalSettingsChangedMeanwhileException($conflicts);
            }

            if ($changes === []) {
                return false;
            }

            // The core's store replaces the whole row, so the rest goes back as it is
            $this->modules->updateSettings(new ModuleName(self::MODULE), [...$row, ...$changes, ...$this->changedAt($changes)]);

            // Who finds something of a block in the search follows who reads it
            if ($this->changesWhoReads($changes, PortalBlock::Statutes, PortalBlock::InternalRules)) {
                RefreshRuleSearchDocuments::all();
            }

            if ($this->changesWhoReads($changes, PortalBlock::Assembly, PortalBlock::HeldAssemblies)) {
                RefreshAssemblySearchDocuments::all();
            }

            if ($this->changesWhoReads($changes, PortalBlock::Documents)) {
                RefreshDocumentSearchDocuments::all();
            }

            if ($this->changesWhoReads($changes, ...PortalBlockSearchSource::BLOCKS)) {
                RefreshPortalBlockSearchDocuments::all();
            } elseif (array_intersect_key($changes, [AssociationDetails::SCOPE => true, AssociationDetails::PURPOSES => true]) !== []) {
                RefreshPortalBlockSearchDocuments::refresh(PortalBlock::Association);
            }

            return true;
        });
    }

    /**
     * @param  array<string, bool|string|null>  $changes
     */
    private function changesWhoReads(array $changes, PortalBlock ...$blocks): bool
    {
        return array_any($blocks, static fn (PortalBlock $block): bool => array_key_exists($block->settingKey(), $changes));
    }

    /**
     * @param  array<string, bool|string|null>  $settings
     * @param  array<string, bool|string|null>  $from
     * @return array<string, bool|string|null>
     */
    private function changes(array $settings, array $from): array
    {
        return array_filter($settings, static fn (bool|string|null $value, string $key): bool => $value !== $from[$key], ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param  array<string, bool|string|null>  $changes
     * @return array<string, string>
     */
    private function changedAt(array $changes): array
    {
        $now = now('UTC')->format(DATE_ATOM);
        $association = AssociationDetails::fromSettings([])->toSettings();

        return [
            ...(array_key_exists(Introduction::KEY, $changes) ? [self::INTRODUCTION_CHANGED_AT => $now] : []),
            ...(array_intersect_key($changes, $association) === [] ? [] : [self::ASSOCIATION_CHANGED_AT => $now]),
        ];
    }

    /**
     * The row, locked until the transaction ends. Created empty first when missing (which reads as
     * the defaults), so the first saves ever wait for each other too.
     *
     * @return array<array-key, mixed>
     */
    private function storedForUpdate(): array
    {
        $now = now();
        SettingModel::query()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'key' => self::ROW,
            'value' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->stored(SettingModel::query()->lockForUpdate());
    }

    /**
     * The stored settings over the shipped defaults, from the table and never the cache nor the
     * published config: that one holds only the defaults when the row could not be read, and
     * writing them back would erase what the site saved.
     *
     * @param  Builder<SettingModel>  $query
     * @return array<array-key, mixed>
     *
     * @throws PortalSettingsUnavailableException
     */
    private function stored(Builder $query): array
    {
        try {
            $value = $query->where('key', self::ROW)->value('value');
        } catch (Throwable) {
            throw PortalSettingsUnavailableException::unreadable();
        }

        $stored = is_string($value) ? json_decode($value, true) : null;

        return [...$this->store->defaults(dirname(__DIR__, 3)), ...(is_array($stored) ? $stored : [])];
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
