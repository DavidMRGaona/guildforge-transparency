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
