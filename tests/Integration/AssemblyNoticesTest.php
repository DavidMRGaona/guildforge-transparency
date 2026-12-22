<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Modules\Transparency\Application\Services\AssemblyNoticesInterface;
use Modules\Transparency\Domain\Enums\AssemblyNoticeKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Infrastructure\Notices\Jobs\SendAssemblyNoticeJob;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Notifications\AssemblyNotification;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\RunsMemberNotices;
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
        $notice = $this->notices()[0];
        $this->assertSame('2027-03-05 18:00', $notice->plan->heldAt->format('Y-m-d H:i'));
        $this->assertSame('Biblioteca', $notice->plan->place);
    }

    public function test_changing_date_or_place_is_told_with_what_it_was(): void
    {
        $assembly = $this->assemblyMembersKnow();

        $assembly->update(['held_at' => '2027-03-08 18:00:00', 'place' => 'Biblioteca']);
        $this->after(10);

        $this->assertSame([AssemblyNoticeKind::Called, AssemblyNoticeKind::Changed], $this->told());
        $notice = $this->notices()[1];
        $this->assertSame('2027-03-01', $notice->before?->heldAt->format('Y-m-d'));
        $this->assertSame('Local social', $notice->before->place);
        $this->assertSame('2027-03-08', $notice->plan->heldAt->format('Y-m-d'));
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
        $this->assertSame('2027-03-01', $this->notices()[1]->plan->heldAt->format('Y-m-d'));
        $this->assertDatabaseCount('transparency_assembly_notices', 0);
    }

    public function test_one_cancelled_with_another_date_names_the_date_members_knew(): void
    {
        $assembly = $this->assemblyMembersKnow();

        $assembly->update(['held_at' => '2027-03-20 18:00:00']);
        $assembly->update(['status' => AssemblyStatus::Cancelled]);
        $this->after(10);

        $this->assertSame('2027-03-01', $this->notices()[1]->plan->heldAt->format('Y-m-d'));
    }

    public function test_one_already_past_is_never_told(): void
    {
        $this->assembly(['held_at' => '2027-02-01 09:59:00']);
        $this->assembly(['held_at' => '2026-05-01 18:00:00', 'status' => AssemblyStatus::Held]);

        $this->after(120);
        Notification::assertNothingSent();
        $this->assertSame([], $this->pending(SendAssemblyNoticeJob::class));
    }

    public function test_one_that_starts_during_the_wait_is_not_told(): void
    {
        $this->assembly(['held_at' => '2027-02-01 10:10:00']);
        $later = $this->assembly(['held_at' => '2027-02-01 10:11:00']);

        $this->after(10);

        $this->assertSame([$later->id], array_map(static fn (AssemblyNotification $notice): string => $notice->assemblyId, $this->notices()));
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
        $this->assertSame('Local social', $this->notices()[0]->before?->place);
    }

    public function test_a_silent_edit_never_stops_a_call_that_is_waiting(): void
    {
        $assembly = $this->assembly();

        $this->silently(fn (): bool => $assembly->update(['place' => 'Biblioteca']));
        $this->after(10);

        $this->assertSame([AssemblyNoticeKind::Called], $this->told());
        $this->assertSame('Biblioteca', $this->notices()[0]->plan->place);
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
