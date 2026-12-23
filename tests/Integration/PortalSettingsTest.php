<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Application\Services\SettingsServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\BoardPay;
use Modules\Transparency\Domain\Enums\PortalAudience;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Exceptions\PortalSettingsChangedMeanwhileException;
use Modules\Transparency\Domain\Exceptions\PortalSettingsUnavailableException;
use Modules\Transparency\Domain\ValueObjects\AssociationDetails;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;
use Throwable;

/**
 * The portal's settings: which blocks are shown, the introduction and what the board writes about
 * the association, kept in the module's settings row without losing anything else in it.
 */
final class PortalSettingsTest extends ModuleTestCase
{
    private const string ROW = 'module_settings:transparency';

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private bool $broken = false;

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
        $this->assertTrue($this->settings()->shows(PortalBlock::Fees));

        config()->set('modules.settings.transparency', 'broken');
        $this->assertTrue($this->settings()->shows(PortalBlock::Fees));
        $this->assertTrue($this->settings()->association()->isEmpty());
    }

    /**
     * What was saved while a block was only shown or hidden still says the same, and what is saved
     * now is read as hidden by a version that only knows a no.
     */
    public function test_who_a_block_is_for_is_kept_as_a_yes_a_no_or_public(): void
    {
        $this->storeRow([PortalBlock::Board->settingKey() => false, PortalBlock::Grants->settingKey() => true]);
        $stored = $this->settings()->current();
        $this->assertSame(PortalAudience::Hidden, $stored->audienceOf(PortalBlock::Board));
        $this->assertSame(PortalAudience::Members, $stored->audienceOf(PortalBlock::Grants));
        $this->assertSame(PortalAudience::Members, $stored->audienceOf(PortalBlock::Statutes));

        $this->settings()->save(new PortalSettingsDTO(hidden: [PortalBlock::Grants], public: [PortalBlock::Statutes]), $stored);

        $row = $this->storedRow();
        $this->assertTrue($row[PortalBlock::Board->settingKey()]);
        $this->assertFalse($row[PortalBlock::Grants->settingKey()]);
        $this->assertSame('public', $row[PortalBlock::Statutes->settingKey()]);
        // Nobody touched them
        $this->assertArrayNotHasKey(PortalBlock::Fees->settingKey(), $row);
        $this->assertSame(PortalAudience::Public, $this->settings()->audienceOf(PortalBlock::Statutes));
    }

    public function test_an_audience_a_block_does_not_admit_is_members_only(): void
    {
        foreach ([PortalBlock::Assembly, PortalBlock::HeldAssemblies, PortalBlock::Documents, PortalBlock::Requests] as $block) {
            config()->set('modules.settings.transparency', [$block->settingKey() => 'public']);
            $this->assertSame(PortalAudience::Members, $this->settings()->audienceOf($block), $block->value);
        }
        foreach ([PortalBlock::Statutes, PortalBlock::InternalRules] as $block) {
            config()->set('modules.settings.transparency', [$block->settingKey() => false]);
            $this->assertSame(PortalAudience::Members, $this->settings()->audienceOf($block), $block->value);
        }

        $given = new PortalSettingsDTO(hidden: [PortalBlock::Statutes], public: [PortalBlock::Documents]);
        $this->assertSame([[], []], [$given->hidden, $given->public]);
    }

    /**
     * Both figures were one block, hidden or shown together, until somebody chooses about each one
     */
    public function test_each_figure_follows_the_former_block_until_it_is_chosen_apart(): void
    {
        $this->storeRow(['show_figures' => false]);
        $read = $this->settings()->current();
        $this->assertSame([PortalBlock::MemberCount, PortalBlock::Fees], $read->hidden);

        $this->settings()->save(new PortalSettingsDTO(hidden: [PortalBlock::MemberCount], public: [PortalBlock::Fees]), $read);

        $this->assertSame(PortalAudience::Hidden, $this->settings()->audienceOf(PortalBlock::MemberCount));
        $this->assertSame(PortalAudience::Public, $this->settings()->audienceOf(PortalBlock::Fees));
    }

    public function test_search_engines_are_let_in_only_after_a_clear_yes(): void
    {
        foreach ([null, 'yes', 1, [true], false] as $stored) {
            config()->set('modules.settings.transparency', [PortalSettingsDTO::SEARCH_ENGINES => $stored]);
            $this->assertFalse($this->settings()->letsSearchEnginesIn());
        }
        config()->set('modules.settings.transparency', 'broken');
        $this->assertFalse($this->settings()->letsSearchEnginesIn());

        $this->assertTrue($this->settings()->save(new PortalSettingsDTO(letsSearchEnginesIn: true)));
        $this->assertTrue($this->settings()->letsSearchEnginesIn());
        $this->assertTrue($this->settings()->current()->letsSearchEnginesIn);
    }

    /**
     * The opposite of the blocks: only a clear yes takes proposals, so neither a new site nor one
     * that updates starts taking them without the board deciding it.
     */
    public function test_proposals_for_the_agenda_are_taken_only_after_a_clear_yes(): void
    {
        $this->assertFalse($this->settings()->takesAgendaProposals());

        foreach ([null, 'yes', 1, [true], false] as $stored) {
            config()->set('modules.settings.transparency', [PortalSettingsDTO::TAKE_PROPOSALS => $stored]);
            $this->assertFalse($this->settings()->takesAgendaProposals());
        }
        config()->set('modules.settings.transparency', 'broken');
        $this->assertFalse($this->settings()->takesAgendaProposals());

        $this->assertTrue($this->settings()->save(new PortalSettingsDTO(takesAgendaProposals: true)));
        $this->assertTrue($this->settings()->takesAgendaProposals());
        $this->assertTrue($this->settings()->current()->takesAgendaProposals);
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

    /**
     * Only what changed from what was read is written, so an older reading never undoes what
     * somebody else saved meanwhile.
     */
    public function test_only_what_changed_since_it_was_read_is_saved(): void
    {
        $settings = $this->settings();
        $read = $settings->current();
        $settings->save(new PortalSettingsDTO(hidden: [PortalBlock::Requests]));

        $this->assertTrue($settings->save(new PortalSettingsDTO(introduction: 'Hola'), $read));

        $this->assertFalse($settings->shows(PortalBlock::Requests));
        $this->assertSame('Hola', $settings->introduction()->text);
    }

    public function test_a_value_somebody_else_changed_meanwhile_is_refused_and_nothing_is_saved(): void
    {
        $settings = $this->settings();
        $read = $settings->current();
        $settings->save(new PortalSettingsDTO(introduction: 'La suya', scope: 'Nacional'));

        try {
            $settings->save(new PortalSettingsDTO(introduction: 'La mía', purposes: 'Jugar'), $read);
            $this->fail('The change was not refused.');
        } catch (PortalSettingsChangedMeanwhileException $exception) {
            $this->assertSame(['introduction'], $exception->keys);
        }

        $this->assertSame('La suya', $settings->introduction()->text);
        $this->assertSame('', $settings->association()->purposes);
    }

    public function test_the_same_change_made_twice_is_no_conflict(): void
    {
        $settings = $this->settings();
        $read = $settings->current();
        $settings->save(new PortalSettingsDTO(hidden: [PortalBlock::Board]));

        $this->assertFalse($settings->save(new PortalSettingsDTO(hidden: [PortalBlock::Board]), $read));
        $this->assertFalse($settings->shows(PortalBlock::Board));
    }

    /**
     * What is stored now, never the configuration published when the request began.
     */
    public function test_the_current_settings_come_from_the_stored_row(): void
    {
        $this->storeRow(['introduction' => 'Guardada', PortalBlock::Requests->settingKey() => false]);
        config()->set('modules.settings.transparency', []);

        $this->assertEquals(new PortalSettingsDTO(introduction: 'Guardada', hidden: [PortalBlock::Requests]), $this->settings()->current());
    }

    public function test_settings_that_cannot_be_read_are_neither_given_nor_overwritten(): void
    {
        $this->storeRow(['introduction' => 'Guardada']);
        $this->breakReadingTheRow();

        foreach (['current' => [], 'save' => [new PortalSettingsDTO(introduction: 'Otra')]] as $method => $arguments) {
            try {
                $this->settings()->{$method}(...$arguments);
                $this->fail($method.' did not fail.');
            } catch (PortalSettingsUnavailableException $exception) {
                $this->assertNotInstanceOf(Throwable::class, $exception->getPrevious());
            }
        }

        $this->broken = false;
        $this->assertSame('Guardada', $this->storedRow()['introduction']);
    }

    /**
     * Two saves at once wait for each other on the row, the first one ever included.
     */
    public function test_the_row_is_locked_before_it_is_compared(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Only PostgreSQL locks rows.');
        }

        DB::enableQueryLog();
        $this->settings()->save(new PortalSettingsDTO(introduction: 'Hola'));

        $reads = array_filter(DB::getQueryLog(), static fn (array $query): bool => str_ends_with((string) $query['query'], 'for update'));
        $this->assertNotSame([], $reads);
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

    private function breakReadingTheRow(): void
    {
        $this->broken = true;
        DB::connection()->beforeExecuting(function (string $query, array $bindings): void {
            if ($this->broken && str_starts_with($query, 'select') && in_array(self::ROW, $bindings, true)) {
                throw new RuntimeException('Connection lost');
            }
        });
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
