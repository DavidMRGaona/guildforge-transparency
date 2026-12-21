<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Application\Services\SettingsServiceInterface;
use Illuminate\Support\Carbon;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\BoardPay;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\ValueObjects\AssociationDetails;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The portal's settings: which blocks are shown, the introduction and what the board writes about
 * the association, kept in the module's settings row without losing anything else in it.
 */
final class PortalSettingsTest extends ModuleTestCase
{
    private const string ROW = 'module_settings:transparency';

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    public function test_every_block_is_shown_until_somebody_hides_it(): void
    {
        foreach (PortalBlock::cases() as $block) {
            $this->assertTrue($this->settings()->shows($block), $block->value);
        }

        $this->settings()->save(new PortalSettingsDTO(hidden: [PortalBlock::Board, PortalBlock::Requests]));

        $this->assertFalse($this->settings()->shows(PortalBlock::Board));
        $this->assertFalse($this->settings()->shows(PortalBlock::Requests));
        $this->assertTrue($this->settings()->shows(PortalBlock::Documents));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unreadable(): iterable
    {
        yield 'null' => [null];
        yield 'a text' => ['no'];
        yield 'an empty text' => [''];
        yield 'a number' => [0];
        yield 'a list' => [[false]];
    }

    #[DataProvider('unreadable')]
    public function test_a_visibility_that_is_not_a_yes_or_no_counts_as_shown(mixed $stored): void
    {
        config()->set('modules.settings.transparency', [PortalBlock::Board->settingKey() => $stored]);

        $this->assertTrue($this->settings()->shows(PortalBlock::Board));
    }

    public function test_settings_that_are_missing_or_not_a_map_show_every_block(): void
    {
        config()->set('modules.settings.transparency');
        $this->assertTrue($this->settings()->shows(PortalBlock::Figures));

        config()->set('modules.settings.transparency', 'broken');
        $this->assertTrue($this->settings()->shows(PortalBlock::Figures));
        $this->assertTrue($this->settings()->association()->isEmpty());
    }

    public function test_the_association_details_are_cleaned_and_kept(): void
    {
        $this->settings()->save(new PortalSettingsDTO(
            foundedOn: '1998-04-23',
            scope: "  Autonómico\n(Madrid)\u{202E} ",
            purposes: "Jugar en compañía.\r\n\r\nDifundir el <b>rol</b>.",
            boardPay: BoardPay::Unpaid,
        ));

        $details = $this->settings()->association();
        $this->assertSame('1998-04-23', $details->foundedOn);
        $this->assertSame('Autonómico (Madrid)', $details->scope);
        $this->assertSame("Jugar en compañía.\n\nDifundir el <b>rol</b>.", $details->purposes);
        $this->assertSame(BoardPay::Unpaid, $details->boardPay);
    }

    public function test_stored_details_that_cannot_be_read_are_empty(): void
    {
        config()->set('modules.settings.transparency', [
            AssociationDetails::FOUNDED_ON => '2026-02-31',
            AssociationDetails::SCOPE => ['Nacional'],
            AssociationDetails::PURPOSES => 12,
            AssociationDetails::BOARD_PAY => 'sometimes',
        ]);

        $this->assertTrue($this->settings()->association()->isEmpty());
    }

    public function test_saving_keeps_the_settings_this_form_does_not_know(): void
    {
        $this->storeRow(['something_else' => ['kept' => true], 'introduction' => 'Antes']);

        $this->settings()->save(new PortalSettingsDTO(introduction: 'Ahora'));

        $row = $this->storedRow();
        $this->assertSame(['kept' => true], $row['something_else']);
        $this->assertSame('Ahora', $row['introduction']);
    }

    /**
     * The published configuration falls back to the shipped defaults when the row could not be
     * read at boot: writing it back whole would erase what the site saved.
     */
    public function test_saving_starts_from_the_stored_row_never_from_the_published_configuration(): void
    {
        $this->storeRow(['something_else' => 'kept']);
        config()->set('modules.settings.transparency', ['introduction' => '']);

        $this->settings()->save(new PortalSettingsDTO(introduction: 'Ahora'));

        $this->assertSame('kept', $this->storedRow()['something_else']);
    }

    public function test_the_dates_move_only_when_the_text_of_each_block_changes(): void
    {
        $this->assertNull($this->settings()->introductionChangedAt());
        $this->assertNull($this->settings()->associationChangedAt());

        $this->travelTo(Carbon::parse('2027-01-10 10:00:00', 'UTC'));
        $this->settings()->save(new PortalSettingsDTO(introduction: 'Hola', scope: 'Nacional'));

        $this->travelTo(Carbon::parse('2027-02-10 10:00:00', 'UTC'));
        $this->settings()->save(new PortalSettingsDTO(introduction: 'Hola', scope: 'Provincial', hidden: [PortalBlock::Board]));

        $this->assertSame('2027-01-10T10:00:00+00:00', $this->settings()->introductionChangedAt()?->format(DATE_ATOM));
        $this->assertSame('2027-02-10T10:00:00+00:00', $this->settings()->associationChangedAt()?->format(DATE_ATOM));
    }

    public function test_a_stored_date_that_cannot_be_read_is_no_date(): void
    {
        config()->set('modules.settings.transparency', ['introduction_changed_at' => 'ayer', 'association_changed_at' => 5]);

        $this->assertNull($this->settings()->introductionChangedAt());
        $this->assertNull($this->settings()->associationChangedAt());
    }

    private function settings(): PortalSettingsInterface
    {
        return app(PortalSettingsInterface::class);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function storeRow(array $values): void
    {
        app(SettingsServiceInterface::class)->set(self::ROW, json_encode($values, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function storedRow(): array
    {
        $row = json_decode((string) app(SettingsServiceInterface::class)->getStored(self::ROW), true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($row);

        return $row;
    }
}
