<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Modules\Transparency\Application\Services\AssemblyNoticesInterface;
use Modules\Transparency\Domain\Enums\AssemblyNoticeKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendAssemblyNoticeJob;
use Modules\Transparency\Infrastructure\Notices\NoticeRecovery;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Notifications\AssemblyNotification;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\RunsMemberNotices;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Members hear of an assembly ten minutes after the last edit, and only of how it ended up.
 */
final class AssemblyNoticesTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesAssemblies;
    use RunsMemberNotices;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private UserModel $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->keepNoticeJobs();
        $this->member = $this->member();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_calling_one_is_told_ten_minutes_later(): void
    {
        $this->assembly();

        $this->after(9, 59);
        $this->assertSame([], $this->told());

        $this->after(0, 1);
        $this->assertSame([AssemblyNoticeKind::Called], $this->told());
    }

    public function test_every_edit_starts_the_wait_again_and_the_notice_has_the_final_result(): void
    {
        $assembly = $this->assembly();
        $this->after(8);
        $assembly->update(['held_at' => '2027-03-05 18:00:00']);
        $this->after(8);
        $assembly->update(['place' => 'Biblioteca']);
        $this->after(9, 59);
        $this->assertSame([], $this->told());

        $this->after(0, 1);

        $this->assertSame([AssemblyNoticeKind::Called], $this->told());
        $this->assertSame('Fecha y hora: 05/03/2027 19:00 · Lugar: Biblioteca', $this->bodyOf($this->notices()[0]));
    }

    public function test_changing_date_or_place_is_told_with_what_it_was(): void
    {
        $assembly = $this->assemblyMembersKnow();

        $assembly->update(['held_at' => '2027-03-08 18:00:00', 'place' => 'Biblioteca']);
        $this->after(10);

        $this->assertSame([AssemblyNoticeKind::Called, AssemblyNoticeKind::Changed], $this->told());
        $notice = $this->notices()[1];
        $this->assertSame('Fecha y hora: 01/03/2027 19:00 → 08/03/2027 19:00 · Lugar: Local social → Biblioteca', $this->bodyOf($notice));
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, string|null>, string}>
     */
    public static function changesOfTheSecondCall(): iterable
    {
        $second = ['second_call_at' => '2027-03-01 18:30:00'];

        yield 'added' => [[], $second, 'Segunda convocatoria: ninguna → 19:30'];
        yield 'moved the same day' => [$second, ['second_call_at' => '2027-03-01 19:00:00'], 'Segunda convocatoria: 19:30 → 20:00'];
        yield 'moved to another day' => [$second, ['second_call_at' => '2027-03-02 18:30:00'], 'Segunda convocatoria: 01/03/2027 19:30 → 02/03/2027 19:30'];
        yield 'taken away' => [$second, ['second_call_at' => null], 'Segunda convocatoria: 19:30 → ninguna'];
        yield 'both put off a week' => [
            $second,
            ['held_at' => '2027-03-08 18:00:00', 'second_call_at' => '2027-03-08 18:30:00'],
            'Fecha y hora: 01/03/2027 19:00 → 08/03/2027 19:00 · Segunda convocatoria: 01/03/2027 19:30 → 08/03/2027 19:30',
        ];
        yield 'only the first one' => [$second, ['held_at' => '2027-03-01 17:45:00'], 'Fecha y hora: 01/03/2027 19:00 → 01/03/2027 18:45'];
    }

    /**
     * @param  array<string, string>  $before
     * @param  array<string, string|null>  $change
     */
    #[DataProvider('changesOfTheSecondCall')]
    public function test_a_change_of_the_second_call_is_told_like_one_of_the_date(array $before, array $change, string $body): void
    {
        $assembly = $this->assembly($before);
        $this->after(10);

        $assembly->update($change);
        $this->after(9, 59);
        $this->assertSame([AssemblyNoticeKind::Called], $this->told());
        $this->after(0, 1);

        $this->assertSame([AssemblyNoticeKind::Called, AssemblyNoticeKind::Changed], $this->told());
        $this->assertSame($body, $this->bodyOf($this->notices()[1]));
    }

    /**
     * @return iterable<string, array{?string, string, array<string, mixed>, ?string}>
     */
    public static function changesAfterTheFirstCall(): iterable
    {
        $tomorrow = '2027-03-02 18:00:00';

        yield 'the second one taken away' => [$tomorrow, '18:30', ['second_call_at' => null], 'Segunda convocatoria: 02/03/2027 19:00 → ninguna'];
        yield 'the second one brought forward' => [$tomorrow, '18:30', ['second_call_at' => '2027-03-01 20:00:00'], 'Segunda convocatoria: 02/03/2027 19:00 → 01/03/2027 21:00'];
        yield 'the second one brought forward to a time gone by' => [$tomorrow, '18:30', ['second_call_at' => '2027-03-01 18:15:00'], 'Segunda convocatoria: 02/03/2027 19:00 → 01/03/2027 19:15'];
        yield 'the second one put off' => [$tomorrow, '18:30', ['second_call_at' => '2027-03-03 18:00:00'], 'Segunda convocatoria: 02/03/2027 19:00 → 03/03/2027 19:00'];
        yield 'a second one added' => [null, '18:30', ['second_call_at' => $tomorrow], 'Segunda convocatoria: ninguna → 02/03/2027 19:00'];
        yield 'the place' => [$tomorrow, '18:30', ['place' => 'Biblioteca'], 'Lugar: Local social → Biblioteca'];
        yield 'the place, without a second one' => [null, '18:30', ['place' => 'Biblioteca'], null];
        yield 'the place, once the second one has started' => ['2027-03-01 18:30:00', '18:30', ['place' => 'Biblioteca'], null];
        yield 'the second one taken away once it has started' => ['2027-03-01 18:30:00', '18:30', ['second_call_at' => null], null];
        yield 'marked as held' => [$tomorrow, '18:30', ['status' => AssemblyStatus::Held], null];
    }

    /**
     * Members hear of a change until the last call starts, the one they knew or the one left, whichever
     * is later; without a second one, until the assembly starts, as ever.
     *
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('changesAfterTheFirstCall')]
    public function test_a_change_after_the_first_call_is_told_until_the_last_one_starts(?string $secondCall, string $time, array $change, ?string $body): void
    {
        $assembly = $this->assembly(['second_call_at' => $secondCall]);
        $this->after(10);
        Carbon::setTestNow(Carbon::parse('2027-03-01 '.$time, 'UTC'));

        $assembly->update($change);
        $this->after(9, 59);
        $this->assertSame([AssemblyNoticeKind::Called], $this->told(), 'No call starts meanwhile, so it waits');
        $this->after(0, 1);

        $this->assertSame($body === null ? [AssemblyNoticeKind::Called] : [AssemblyNoticeKind::Called, AssemblyNoticeKind::Changed], $this->told());

        if ($body !== null) {
            $this->assertSame($body, $this->bodyOf($this->notices()[1]));
        }
    }

    public function test_two_saves_in_a_row_after_the_first_call_are_told_from_what_members_knew(): void
    {
        $assembly = $this->assembly(['second_call_at' => '2027-03-02 18:00:00']);
        $this->after(10);
        Carbon::setTestNow(Carbon::parse('2027-03-01 18:30:00', 'UTC'));

        $assembly->update(['second_call_at' => null]);
        $this->after(5);
        $assembly->update(['place' => 'Biblioteca']);
        $this->after(10);

        $this->assertSame([AssemblyNoticeKind::Called, AssemblyNoticeKind::Changed], $this->told());
        $this->assertSame('Segunda convocatoria: 02/03/2027 19:00 → ninguna · Lugar: Local social → Biblioteca', $this->bodyOf($this->notices()[1]));
    }

    public function test_one_cancelled_or_deleted_between_its_two_calls_is_told(): void
    {
        $dates = ['second_call_at' => '2027-03-02 18:00:00'];
        [$cancelled, $deleted, $alone] = [$this->assembly($dates), $this->assembly($dates), $this->assembly()];
        $this->after(10);
        Carbon::setTestNow(Carbon::parse('2027-03-01 18:30:00', 'UTC'));

        $cancelled->update(['status' => AssemblyStatus::Cancelled]);
        $deleted->delete();
        $alone->update(['status' => AssemblyStatus::Cancelled]);
        $this->after(10);

        $told = array_slice($this->notices(), 3);
        $this->assertSame([AssemblyNoticeKind::Cancelled, AssemblyNoticeKind::Cancelled], array_column($told, 'kind'));
        $this->assertEqualsCanonicalizing([$cancelled->id, $deleted->id], array_column($told, 'assemblyId'));
        $this->assertTrue($told[0]->stillStands());

        // Once the second one has started nobody expects it any more
        Carbon::setTestNow(Carbon::parse('2027-03-02 18:00:00', 'UTC'));
        $this->assertFalse($told[0]->stillStands());
    }

    /**
     * @return iterable<string, array{callable(AssemblyModel): mixed}>
     */
    public static function waysToCallOff(): iterable
    {
        yield 'cancelled' => [static fn (AssemblyModel $assembly): bool => $assembly->refresh()->update(['status' => AssemblyStatus::Cancelled])];
        yield 'deleted' => [static fn (AssemblyModel $assembly): ?bool => $assembly->refresh()->delete()];
    }

    /**
     * It took place at its first call: whatever is done with it afterwards calls nothing off, with or
     * without a change still waiting when it was marked.
     *
     * @param  callable(AssemblyModel): mixed  $callOff
     */
    #[DataProvider('waysToCallOff')]
    public function test_one_marked_as_held_says_nothing_when_it_is_called_off_before_its_second_call(callable $callOff): void
    {
        $dates = ['second_call_at' => '2027-03-02 18:00:00'];
        [$quiet, $changed] = [$this->assembly($dates), $this->assembly($dates)];
        $this->after(10);
        Carbon::setTestNow(Carbon::parse('2027-03-01 19:30:00', 'UTC'));
        $changed->update(['place' => 'Biblioteca']);
        $quiet->update(['status' => AssemblyStatus::Held]);
        $changed->update(['status' => AssemblyStatus::Held]);

        $callOff($quiet);
        $callOff($changed);
        $this->after(60);
        $this->assertSame([AssemblyNoticeKind::Called, AssemblyNoticeKind::Called], $this->told());

        // Nor does deleting it once cancelled
        AssemblyModel::query()->get()->each->delete();
        $this->after(60);
        $this->assertCount(2, $this->told());
        $this->assertDatabaseCount('transparency_assembly_notices', 0);
    }

    /**
     * Written with another date and marked as held in the same save, before the first call members
     * were told of: they still expect that one, so calling it off is told.
     *
     * @param  callable(AssemblyModel): mixed  $callOff
     */
    #[DataProvider('waysToCallOff')]
    public function test_one_marked_as_held_before_the_first_call_members_expect_is_told_when_it_is_called_off(callable $callOff): void
    {
        $alone = $this->assembly();
        $withSecond = $this->assembly(['second_call_at' => '2027-03-02 18:00:00']);
        $this->after(10);
        $alone->update(['held_at' => '2027-01-15 18:00:00', 'status' => AssemblyStatus::Held]);
        $withSecond->update(['held_at' => '2027-01-15 18:00:00', 'second_call_at' => null, 'status' => AssemblyStatus::Held]);
        $this->after(60);
        $this->assertCount(2, $this->told());

        $callOff($alone);
        $callOff($withSecond);
        $this->after(10);

        $told = array_slice($this->notices(), 2);
        $this->assertSame([AssemblyNoticeKind::Cancelled, AssemblyNoticeKind::Cancelled], array_column($told, 'kind'));

        foreach ($told as $notice) {
            $this->assertTrue($notice->stillStands());
            $this->assertSame('Desconvocada: asamblea general ordinaria del 01/03/2027 19:00', $notice->toSiteNotification($this->member)?->title);
        }
    }

    /**
     * The portal already showed the new second call although its notice was still waiting
     *
     * @param  callable(AssemblyModel): mixed  $callOff
     */
    #[DataProvider('waysToCallOff')]
    public function test_one_called_off_with_its_new_second_call_still_waiting_is_told(callable $callOff): void
    {
        [$added, $putOff] = [$this->assembly(), $this->assembly(['second_call_at' => '2027-03-01 18:30:00'])];
        $this->after(10);

        Carbon::setTestNow(Carbon::parse('2027-03-01 18:35:00', 'UTC'));
        $added->update(['second_call_at' => '2027-03-02 18:00:00']);
        $putOff->update(['second_call_at' => '2027-03-02 18:00:00']);
        $this->after(3);
        $callOff($added);
        $callOff($putOff);
        $this->after(9, 59);
        $this->assertSame([AssemblyNoticeKind::Called, AssemblyNoticeKind::Called], $this->told());
        $this->after(0, 1);

        $told = array_slice($this->notices(), 2);
        $this->assertSame([AssemblyNoticeKind::Cancelled, AssemblyNoticeKind::Cancelled], array_column($told, 'kind'));

        foreach ($told as $notice) {
            $this->assertTrue($notice->stillStands());
            $this->assertStringContainsString('02/03/2027 19:00', strip_tags((string) $notice->toMail($this->member)->render()));
        }
    }

    /**
     * @param  callable(AssemblyModel): mixed  $callOff
     */
    #[DataProvider('waysToCallOff')]
    public function test_calling_off_what_nobody_heard_of_or_what_was_saved_silently_says_nothing(callable $callOff): void
    {
        $new = $this->assembly(['second_call_at' => '2027-03-02 18:00:00']);
        $this->after(5);
        $callOff($new);
        $this->after(60);
        $this->assertSame([], $this->told());

        $known = $this->assemblyMembersKnow();
        Carbon::setTestNow(Carbon::parse('2027-03-01 18:05:00', 'UTC'));
        $known->update(['second_call_at' => '2027-03-02 18:00:00']);
        $this->silently(static fn (): mixed => $callOff($known));
        $this->after(60);
        $this->assertSame([AssemblyNoticeKind::Called], $this->told());
    }

    /**
     * Put off whole and called off before anybody was told: they look for the date they know
     */
    public function test_one_called_off_while_it_was_put_off_whole_names_the_date_members_knew(): void
    {
        $assembly = $this->assembly(['second_call_at' => '2027-03-01 18:30:00']);
        $this->after(10);

        $assembly->update(['held_at' => '2027-03-08 18:00:00', 'second_call_at' => '2027-03-08 18:30:00']);
        $assembly->update(['status' => AssemblyStatus::Cancelled]);
        $this->after(10);

        $notice = $this->notices()[1];
        $this->bodyOf($notice);
        $this->assertSame('Desconvocada: asamblea general ordinaria del 01/03/2027 19:00', $notice->toSiteNotification($this->member)?->title);
    }

    /**
     * Called before there were notices, it was read in the portal: its new second call is a change
     */
    public function test_a_second_call_added_after_the_first_one_to_an_assembly_without_notice_is_a_change(): void
    {
        [$added, $putOff] = AssemblyModel::withoutEvents(fn (): array => [$this->assembly(), $this->assembly(['second_call_at' => '2027-03-01 18:03:00'])]);
        Carbon::setTestNow(Carbon::parse('2027-03-01 18:05:00', 'UTC'));

        $added->update(['second_call_at' => '2027-03-02 18:00:00']);
        $putOff->update(['second_call_at' => '2027-03-02 18:00:00']);
        $this->after(10);

        $this->assertSame([AssemblyNoticeKind::Changed, AssemblyNoticeKind::Changed], $this->told());
        $this->assertSame([
            'Segunda convocatoria: ninguna → 02/03/2027 19:00',
            'Segunda convocatoria: 01/03/2027 19:03 → 02/03/2027 19:00',
        ], array_map($this->bodyOf(...), $this->notices()));
    }

    /**
     * @return iterable<string, array{AssemblyStatus, array<string, string>, int, int, list<AssemblyNoticeKind>}>
     */
    public static function calledAgain(): iterable
    {
        [$called, $changed, $cancelled] = [AssemblyNoticeKind::Called, AssemblyNoticeKind::Changed, AssemblyNoticeKind::Cancelled];

        foreach (['alone' => [], 'with another place' => ['place' => 'Biblioteca']] as $name => $extra) {
            yield 'cancelled and back at once, '.$name => [AssemblyStatus::Cancelled, $extra, 2, 2, [$called, $changed]];
            yield 'cancelled and back once told, '.$name => [AssemblyStatus::Cancelled, $extra, 2, 12, [$called, $cancelled, $called]];
            yield 'cancelled once told of the change, '.$name => [AssemblyStatus::Cancelled, $extra, 12, 2, [$called, $changed]];
            yield 'held and back at once, '.$name => [AssemblyStatus::Held, $extra, 2, 2, [$called, $changed]];
            yield 'held and back later, '.$name => [AssemblyStatus::Held, $extra, 2, 12, [$called, $changed]];
            yield 'held once told of the change, '.$name => [AssemblyStatus::Held, $extra, 12, 12, [$called, $changed]];
        }
    }

    /**
     * Marked by mistake with a new second call still waiting, and called again: members hear of
     * whatever is different from what they were told, once.
     *
     * @param  array<string, string>  $extra
     * @param  list<AssemblyNoticeKind>  $told
     */
    #[DataProvider('calledAgain')]
    public function test_a_change_is_never_lost_by_marking_the_assembly_and_calling_it_again(AssemblyStatus $status, array $extra, int $before, int $after, array $told): void
    {
        $assembly = $this->assemblyMembersKnow();
        Carbon::setTestNow(Carbon::parse('2027-03-01 18:05:00', 'UTC'));

        $assembly->update(['second_call_at' => '2027-03-02 18:00:00', ...$extra]);
        $this->after($before);
        $assembly->update(['status' => $status]);
        $this->after($after);
        $assembly->update(['status' => AssemblyStatus::Called]);
        $this->after(60);

        $this->assertSame($told, $this->told());
    }

    public function test_a_change_that_cannot_wait_for_the_second_call_is_told_at_once(): void
    {
        $assembly = $this->assembly(['second_call_at' => '2027-03-01 18:30:00']);
        $this->after(10);
        Carbon::setTestNow(Carbon::parse('2027-03-01 18:25:00', 'UTC'));

        $assembly->update(['second_call_at' => null]);
        $this->runNoticeJobs();

        $this->assertSame([AssemblyNoticeKind::Called, AssemblyNoticeKind::Changed], $this->told());
    }

    /**
     * Without a second call before or after, one moved to a date gone by says nothing, as ever
     */
    public function test_one_moved_to_a_past_date_without_a_second_call_says_nothing(): void
    {
        $assembly = $this->assemblyMembersKnow();

        $assembly->update(['held_at' => '2027-01-15 18:00:00']);
        $this->after(120);

        $this->assertSame([AssemblyNoticeKind::Called], $this->told());
    }

    public function test_the_call_names_the_second_one_only_when_there_is_one(): void
    {
        $this->assembly(['second_call_at' => '2027-03-01 18:30:00']);
        $this->after(10);
        $this->assembly(['second_call_at' => '2027-03-02 18:00:00']);
        $this->after(10);
        $this->assembly();
        $this->after(10);

        $this->assertSame([
            'Fecha y hora: 01/03/2027 19:00 · Segunda convocatoria: 19:30 · Lugar: Local social',
            'Fecha y hora: 01/03/2027 19:00 · Segunda convocatoria: 02/03/2027 19:00 · Lugar: Local social',
            'Fecha y hora: 01/03/2027 19:00 · Lugar: Local social',
        ], array_map($this->bodyOf(...), $this->notices()));
    }

    public function test_a_second_call_saved_silently_is_never_told(): void
    {
        $assembly = $this->assemblyMembersKnow();

        $this->silently(fn (): bool => $assembly->update(['second_call_at' => '2027-03-01 18:30:00']));
        $this->after(120);
        $this->assertSame([AssemblyNoticeKind::Called], $this->told());

        // The next change counts from it
        $assembly->update(['place' => 'Biblioteca']);
        $this->after(10);
        $this->assertSame('Lugar: Local social → Biblioteca', $this->bodyOf($this->notices()[1]));
    }

    /**
     * The assemblies and what members last heard of them as they were before there were second calls:
     * updating the module tells nobody, then or on the next save.
     */
    public function test_updating_the_module_tells_nobody(): void
    {
        $assembly = $this->assemblyMembersKnow();
        $migration = require __DIR__.'/../../database/migrations/2026_12_22_600001_add_second_call_to_transparency_assembly_tables.php';
        $this->assertIsObject($migration);
        $this->assertTrue(method_exists($migration, 'up') && method_exists($migration, 'down'));

        $migration->down();
        $this->assertFalse(Schema::hasColumn('transparency_assemblies', 'second_call_at'));
        $this->assertFalse(Schema::hasColumn('transparency_assembly_notices', 'announced_second_call_at'));
        $migration->up();

        $assembly = AssemblyModel::query()->findOrFail($assembly->id);
        $this->assertNull($assembly->second_call_at);
        $this->assertSame(0, $assembly->schedule_sequence);
        $this->assertTrue(app(NoticeRecovery::class)->run());
        $assembly->update(['agenda' => ['Otro punto'], 'second_call_at' => null]);
        $this->after(120);
        $this->assertSame([AssemblyNoticeKind::Called], $this->told());

        $assembly->update(['place' => 'Biblioteca']);
        $this->after(10);
        $this->assertSame('Lugar: Local social → Biblioteca', $this->bodyOf($this->notices()[1]));
    }

    public function test_changing_back_or_changing_the_agenda_says_nothing(): void
    {
        $assembly = $this->assemblyMembersKnow();

        $assembly->update(['agenda' => ['Otro punto']]);
        $assembly->update(['place' => 'Biblioteca']);
        $assembly->update(['place' => 'Local social']);
        $this->after(120);

        $this->assertSame([AssemblyNoticeKind::Called], $this->told());
    }

    public function test_calling_and_cancelling_within_the_wait_says_nothing(): void
    {
        $assembly = $this->assembly();
        $this->after(5);
        $assembly->update(['status' => AssemblyStatus::Cancelled]);
        $this->after(120);

        Notification::assertNothingSent();
    }

    public function test_calling_and_deleting_within_the_wait_says_nothing(): void
    {
        $assembly = $this->assembly();
        $this->after(5);
        $assembly->delete();
        $this->after(120);

        Notification::assertNothingSent();
        $this->assertDatabaseCount('transparency_assembly_notices', 0);
    }

    public function test_cancelling_and_calling_again_are_told(): void
    {
        $assembly = $this->assemblyMembersKnow();
        $assembly->update(['status' => AssemblyStatus::Cancelled]);
        $this->after(10);
        $assembly->update(['status' => AssemblyStatus::Called]);
        $this->after(10);

        $this->assertSame([AssemblyNoticeKind::Called, AssemblyNoticeKind::Cancelled, AssemblyNoticeKind::Called], $this->told());
    }

    public function test_deleting_one_members_know_of_is_told_as_cancelled(): void
    {
        $assembly = $this->assemblyMembersKnow();

        $assembly->delete();
        $this->after(10);

        $this->assertSame([AssemblyNoticeKind::Called, AssemblyNoticeKind::Cancelled], $this->told());
        $this->assertSame('2027-03-01', $this->notices()[1]->known?->heldAt->format('Y-m-d'));
    }

    public function test_one_cancelled_with_another_date_names_the_date_members_knew(): void
    {
        $assembly = $this->assemblyMembersKnow();

        $assembly->update(['held_at' => '2027-03-20 18:00:00']);
        $assembly->update(['status' => AssemblyStatus::Cancelled]);
        $this->after(10);

        $this->assertSame('2027-03-01', $this->notices()[1]->known?->heldAt->format('Y-m-d'));
    }

    public function test_one_already_past_is_never_told(): void
    {
        $this->assembly(['held_at' => '2027-02-01 09:59:00']);
        $this->assembly(['held_at' => '2026-05-01 18:00:00', 'status' => AssemblyStatus::Held]);

        $this->after(120);
        Notification::assertNothingSent();
        $this->assertSame([], $this->pending(SendAssemblyNoticeJob::class));
    }

    public function test_what_starts_before_the_wait_ends_is_told_at_once(): void
    {
        $soon = $this->assembly(['held_at' => '2027-02-01 10:10:00']);
        $this->assembly(['held_at' => '2027-02-01 10:11:00']);

        $this->after(0);

        $this->assertSame([$soon->id], array_map(static fn (AssemblyNotification $notice): string => $notice->assemblyId, $this->notices()));
    }

    public function test_cancelling_or_putting_off_one_about_to_start_is_told_at_once(): void
    {
        $cancelled = $this->assembly(['held_at' => '2027-02-01 10:18:00']);
        $putOff = $this->assembly(['held_at' => '2027-02-01 10:18:00']);
        $this->after(10);

        $cancelled->update(['status' => AssemblyStatus::Cancelled]);
        $putOff->update(['held_at' => '2027-02-08 10:18:00']);
        $this->after(0);

        $this->assertSame([AssemblyNoticeKind::Cancelled, AssemblyNoticeKind::Changed], array_slice($this->told(), 2));
    }

    public function test_a_past_one_put_off_to_a_date_to_come_waits_like_any_change(): void
    {
        $assembly = $this->assembly(['held_at' => '2027-02-01 18:00:00']);
        $this->after(10);
        $this->after(24 * 60);

        $assembly->update(['held_at' => '2027-03-11 18:00:00']);
        $this->after(9);
        $this->assertSame([AssemblyNoticeKind::Called], $this->told());

        $assembly->update(['held_at' => '2027-03-01 18:00:00']);
        $this->after(10);
        $this->assertSame([AssemblyNoticeKind::Called, AssemblyNoticeKind::Changed], $this->told());
        $this->assertStringContainsString('01/03/2027', (string) $this->bodyOf($this->notices()[1]));
    }

    public function test_one_called_before_there_were_notices_is_told_when_it_changes_is_cancelled_or_deleted(): void
    {
        [$changed, $cancelled, $deleted] = AssemblyModel::withoutEvents(fn (): array => [$this->assembly(), $this->assembly(), $this->assembly()]);
        $this->assertDatabaseCount('transparency_assembly_notices', 0);

        $changed->update(['place' => 'Biblioteca']);
        $cancelled->update(['status' => AssemblyStatus::Cancelled]);
        $deleted->delete();
        $this->after(10);

        $this->assertSame([AssemblyNoticeKind::Changed, AssemblyNoticeKind::Cancelled, AssemblyNoticeKind::Cancelled], $this->told());
        $this->assertSame('Lugar: Local social → Biblioteca', $this->bodyOf($this->notices()[0]));
    }

    public function test_one_written_with_a_past_date_by_mistake_is_told_as_called_once_corrected(): void
    {
        $assembly = $this->assembly(['held_at' => '2026-03-01 18:00:00']);

        $assembly->update(['held_at' => '2027-03-01 18:00:00']);
        $this->after(10);

        $this->assertSame([AssemblyNoticeKind::Called], $this->told());
    }

    public function test_a_past_one_deleted_or_cancelled_says_nothing(): void
    {
        $first = $this->assemblyMembersKnow();
        $second = $this->assembly();
        $this->after(10);
        Carbon::setTestNow(Carbon::parse('2027-03-01 18:00:00', 'UTC'));

        $first->delete();
        $second->update(['status' => AssemblyStatus::Cancelled]);
        $this->after(120);

        $this->assertSame([AssemblyNoticeKind::Called, AssemblyNoticeKind::Called], $this->told());
    }

    public function test_marking_one_as_held_says_nothing(): void
    {
        $assembly = $this->assemblyMembersKnow();

        $assembly->update(['status' => AssemblyStatus::Held]);
        $this->after(120);

        $this->assertSame([AssemblyNoticeKind::Called], $this->told());
    }

    public function test_a_silent_call_counts_as_told_and_is_logged_with_ids_only(): void
    {
        $log = Log::spy();
        $this->actingAs($this->member);

        $assembly = $this->silently(fn (): AssemblyModel => $this->assembly());
        $this->after(120);
        Notification::assertNothingSent();
        $log->shouldHaveReceived('info')->with('Transparency assembly saved without telling the members', [
            'actor_id' => $this->member->id,
            'assembly_id' => $assembly->id,
        ])->once();

        // From what the silent save left
        $assembly->update(['place' => 'Biblioteca']);
        $this->after(10);
        $this->assertSame([AssemblyNoticeKind::Changed], $this->told());
        $this->assertSame('Local social', $this->notices()[0]->known?->place);
    }

    public function test_a_silent_edit_never_stops_a_call_that_is_waiting(): void
    {
        $assembly = $this->assembly();

        $this->silently(fn (): bool => $assembly->update(['place' => 'Biblioteca']));
        $this->after(10);

        $this->assertSame([AssemblyNoticeKind::Called], $this->told());
        $this->assertStringContainsString('Biblioteca', (string) $this->bodyOf($this->notices()[0]));
    }

    /**
     * The call would go out at 10:10. Brought forward silently to 10:05 it would be past by then and
     * nobody would ever hear of it, so what was waiting goes out at once.
     */
    public function test_a_silent_edit_that_brings_the_assembly_before_the_waiting_notice_sends_it_at_once(): void
    {
        $assembly = $this->assembly();
        $this->after(2);

        $this->silently(fn (): bool => $assembly->update(['held_at' => '2027-02-01 10:05:00']));
        $this->after(0);

        $this->assertSame([AssemblyNoticeKind::Called], $this->told());
        $this->after(120);
        $this->assertCount(1, $this->told());
    }

    /** With nothing waiting it stays silent, however soon it starts */
    public function test_a_silent_edit_with_nothing_waiting_is_never_told_even_when_it_starts_soon(): void
    {
        $assembly = $this->assemblyMembersKnow();

        $this->silently(fn (): bool => $assembly->update(['held_at' => '2027-02-01 10:15:00']));
        $this->after(120);

        $this->assertSame([AssemblyNoticeKind::Called], $this->told());
    }

    /**
     * Called silently counts as known: cancelling or deleting it with the box unticked is told,
     * though nobody got a notice of the call. One whose call was still waiting is not.
     */
    public function test_one_called_silently_is_told_when_it_is_cancelled_or_deleted_and_one_still_waiting_is_not(): void
    {
        $cancelled = $this->silently(fn (): AssemblyModel => $this->assembly());
        $deleted = $this->silently(fn (): AssemblyModel => $this->assembly());
        $waiting = $this->assembly();

        $cancelled->update(['status' => AssemblyStatus::Cancelled]);
        $deleted->delete();
        $waiting->update(['status' => AssemblyStatus::Cancelled]);
        $this->after(10);

        $this->assertSame([AssemblyNoticeKind::Cancelled, AssemblyNoticeKind::Cancelled], $this->told());
        $this->assertEqualsCanonicalizing([$cancelled->id, $deleted->id], array_map(static fn (AssemblyNotification $notice): string => $notice->assemblyId, $this->notices()));
    }

    public function test_cancelling_or_deleting_silently_says_nothing_even_with_a_change_waiting(): void
    {
        $cancelled = $this->assemblyMembersKnow();
        $deleted = $this->assembly();
        $this->after(10);
        $cancelled->update(['place' => 'Biblioteca']);

        $this->silently(fn (): bool => $cancelled->update(['status' => AssemblyStatus::Cancelled]));
        $this->silently(fn (): ?bool => $deleted->delete());
        $this->after(120);

        $this->assertSame([AssemblyNoticeKind::Called, AssemblyNoticeKind::Called], $this->told());
    }

    public function test_the_same_job_run_twice_sends_it_once(): void
    {
        $this->assembly();
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        [$job] = $this->pending(SendAssemblyNoticeJob::class);

        $this->runJob($job);
        $this->runJob($job);
        $this->runDeliveries();

        $this->assertSame([AssemblyNoticeKind::Called], $this->told());
    }

    private function assemblyMembersKnow(): AssemblyModel
    {
        $assembly = $this->assembly();
        $this->after(10);

        return $assembly;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $save
     * @return T
     */
    private function silently(callable $save): mixed
    {
        return app(AssemblyNoticesInterface::class)->silently($save(...));
    }

    /** What the bell would say now */
    private function bodyOf(AssemblyNotification $notice): ?string
    {
        $notice->stillStands();

        return $notice->toSiteNotification($this->member)?->body;
    }

    /**
     * @return list<AssemblyNoticeKind>
     */
    private function told(): array
    {
        return array_map(static fn (AssemblyNotification $notice): AssemblyNoticeKind => $notice->kind, $this->notices());
    }

    /**
     * @return list<AssemblyNotification>
     */
    private function notices(): array
    {
        return $this->noticesTo($this->member, AssemblyNotification::class);
    }
}
