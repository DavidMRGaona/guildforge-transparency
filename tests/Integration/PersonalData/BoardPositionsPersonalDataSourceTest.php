<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataErasureDTO;
use App\Application\PersonalData\Services\PersonalDataReaderInterface;
use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Domain\PersonalData\PersonalDataErasureOutcome;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Domain\Privacy\Exceptions\RetentionPolicyUnavailableException;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Modules\Transparency\Infrastructure\PersonalData\BoardPositionsPersonalDataSource;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;

/**
 * The positions of the board linked to an account: erasing it drops the link at once, and the
 * written name stays while the position is held and the period for former members after it.
 */
final class BoardPositionsPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    use CreatesBoardMembers;

    protected ?string $moduleName = 'transparency';

    protected function personalDataSource(): PersonalDataSourceInterface
    {
        return $this->app->make(BoardPositionsPersonalDataSource::class);
    }

    protected function seedPersonalData(PersonalDataSubject $subject, PersonalDataPerson $person): void
    {
        $this->boardMember('Presidencia', $person->name(), ['user_id' => $subject->userId()]);
    }

    protected function personalDataTables(): array
    {
        return ['transparency_board_members'];
    }

    protected function retainedPersonalDataColumns(): array
    {
        return ['transparency_board_members' => ['display_name']];
    }

    public function test_the_export_holds_the_position_the_written_name_and_its_dates(): void
    {
        $account = UserModel::factory()->create();
        $past = $this->boardMember('Vocalía', 'Ana Escrita', ['user_id' => $account->id, 'starts_on' => '2020-01-10', 'ends_on' => '2022-01-09']);
        $current = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id, 'starts_on' => '2022-01-10']);
        $this->boardMember('Tesorería', 'Berto Escrito');

        $export = $this->personalDataSource()->exportFor(PersonalDataSubject::forAccount($account->id));

        $this->assertSame(['positions' => [
            ['id' => $past->id, 'position' => 'Vocalía', 'name' => 'Ana Escrita', 'starts_on' => '2020-01-10', 'ends_on' => '2022-01-09'],
            ['id' => $current->id, 'position' => 'Presidencia', 'name' => 'Ana Escrita', 'starts_on' => '2022-01-10', 'ends_on' => null],
        ]], $export->data);
        $this->assertSame(
            ['Cargo' => 'Vocalía', 'Nombre publicado' => 'Ana Escrita', 'Inicio' => '10/01/2020', 'Fin' => '09/01/2022'],
            $export->records[0]->fields,
        );
        $this->assertSame('Sin fecha de fin', $export->records[1]->fields['Fin']);
    }

    public function test_a_position_still_held_keeps_the_name_and_counts_from_today_at_the_earliest(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 00:30:00', 'Europe/Madrid'));
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);

        $erasure = $this->eraseAccount($account);

        $this->assertSame(PersonalDataErasureOutcome::RetainedByLaw, $erasure->outcome);
        $this->assertSame(['2032-06-15', true], [$erasure->retainedUntil?->format('Y-m-d'), $erasure->atLeast]);
        $this->assertSame(
            'La asociación conserva el historial de su junta: el nombre se mantiene mientras siga en el cargo y 6 años después de dejarlo.',
            $erasure->retentionReason,
        );
        $this->assertKept($entry, 'Ana Escrita');
    }

    /**
     * The link is gone and nothing says whose name was kept, so there is nothing left to answer for
     */
    public function test_a_second_erasure_finds_nothing_of_the_account(): void
    {
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $this->eraseAccount($account);

        $this->assertSame(PersonalDataErasureOutcome::Erased, $this->eraseAccount($account)->outcome);
        $this->assertKept($entry, 'Ana Escrita');
    }

    public function test_a_position_with_an_end_counts_from_it(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 12:00:00', 'Europe/Madrid'));
        $this->bindPolicy(FakeRetentionPolicy::defaults()->with(RetentionPeriodKey::FormerMembers, 1));
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Vocalía', 'Ana Escrita', ['user_id' => $account->id, 'ends_on' => '2026-01-31']);

        $erasure = $this->eraseAccount($account);

        $this->assertSame(['2027-01-31', false], [$erasure->retainedUntil?->format('Y-m-d'), $erasure->atLeast]);
        $this->assertSame(
            'La asociación conserva el historial de su junta: el nombre se mantiene 1 año después de dejar el cargo.',
            $erasure->retentionReason,
        );
        $this->assertKept($entry, 'Ana Escrita');
    }

    public function test_an_end_still_to_come_counts_from_that_day(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 12:00:00', 'Europe/Madrid'));
        $account = UserModel::factory()->create();
        $this->boardMember('Vocalía', 'Ana Escrita', ['user_id' => $account->id, 'ends_on' => '2028-02-29']);

        // Years never spill over the end of the month
        $this->assertSame('2034-02-28', $this->eraseAccount($account)->retainedUntil?->format('Y-m-d'));
    }

    public function test_with_several_positions_the_latest_day_is_told_and_the_expired_name_goes_at_once(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 12:00:00', 'Europe/Madrid'));
        $account = UserModel::factory()->create();
        $dueToday = $this->boardMember('Secretaría', 'Ana Escrita', ['user_id' => $account->id, 'starts_on' => '2018-01-01', 'ends_on' => '2020-06-15']);
        $dueTomorrow = $this->boardMember('Vocalía', 'Ana Escrita', ['user_id' => $account->id, 'starts_on' => '2018-01-01', 'ends_on' => '2020-06-16']);
        $recent = $this->boardMember('Tesorería', 'Ana Escrita', ['user_id' => $account->id, 'ends_on' => '2025-03-01']);

        $erasure = $this->eraseAccount($account);

        $this->assertSame('2031-03-01', $erasure->retainedUntil?->format('Y-m-d'));
        $this->assertNameErased($dueToday);
        $this->assertSame('Secretaría', $dueToday->refresh()->position);
        $this->assertSame('2020-06-15', $dueToday->ends_on?->format('Y-m-d'));
        $this->assertKept($dueTomorrow, 'Ana Escrita');
        $this->assertKept($recent, 'Ana Escrita');
    }

    /** The one with an end gives the day, and the name of the one without it may stay longer */
    public function test_a_position_without_an_end_makes_any_day_the_earliest_one(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 12:00:00', 'Europe/Madrid'));
        $account = UserModel::factory()->create();
        $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $this->boardMember('Vocalía', 'Ana Escrita', ['user_id' => $account->id, 'ends_on' => '2028-01-31']);

        $erasure = $this->eraseAccount($account);

        $this->assertSame(['2034-01-31', true], [$erasure->retainedUntil?->format('Y-m-d'), $erasure->atLeast]);
        $this->assertStringContainsString('mientras siga en el cargo', (string) $erasure->retentionReason);
    }

    /** Its name is gone already, so it keeps nothing */
    public function test_a_position_without_an_end_nor_a_name_does_not_change_the_day(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 12:00:00', 'Europe/Madrid'));
        $account = UserModel::factory()->create();
        $nameless = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $nameless->newQuery()->whereKey($nameless->id)->update(['display_name' => null]);
        $this->boardMember('Vocalía', 'Ana Escrita', ['user_id' => $account->id, 'ends_on' => '2028-01-31']);

        $erasure = $this->eraseAccount($account);

        $this->assertSame(['2034-01-31', false], [$erasure->retainedUntil?->format('Y-m-d'), $erasure->atLeast]);
        $this->assertStringContainsString('6 años después de dejar el cargo', (string) $erasure->retentionReason);
    }

    /** One that ends today and one still held give the same day, and the second may stay longer */
    #[DataProvider('ordersOfTheSameDay')]
    public function test_with_the_same_day_the_position_still_held_decides(string $first, string $second): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 12:00:00', 'Europe/Madrid'));
        $account = UserModel::factory()->create();
        $ends = ['held' => null, 'over' => '2026-06-15'];
        // Read by id, so both orders are tried
        foreach ([$first, $second] as $place => $which) {
            $entry = $this->boardMember('Vocalía', 'Ana Escrita', ['user_id' => $account->id, 'ends_on' => $ends[$which]]);
            $entry->newQuery()->whereKey($entry->id)->update(['id' => "00000000-0000-7000-8000-00000000000{$place}"]);
        }

        $erasure = $this->eraseAccount($account);

        $this->assertSame(['2032-06-15', true], [$erasure->retainedUntil?->format('Y-m-d'), $erasure->atLeast]);
        $this->assertStringContainsString('mientras siga en el cargo', (string) $erasure->retentionReason);
    }

    /** @return iterable<string, array{string, string}> */
    public static function ordersOfTheSameDay(): iterable
    {
        yield 'the one held first' => ['held', 'over'];
        yield 'the one held last' => ['over', 'held'];
    }

    public function test_only_expired_positions_leave_nothing_retained(): void
    {
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Vocalía', 'Ana Escrita', ['user_id' => $account->id, 'starts_on' => '2010-01-01', 'ends_on' => '2012-01-01']);

        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $this->eraseAccount($account)->outcome);
        $this->assertNameErased($entry);
    }

    public function test_an_unreadable_period_fails_the_whole_erasure_and_changes_nothing(): void
    {
        $this->bindPolicy(FakeRetentionPolicy::failing());
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Vocalía', 'Ana Escrita', ['user_id' => $account->id, 'ends_on' => '2012-01-01', 'starts_on' => '2010-01-01']);
        $subject = PersonalDataSubject::forAccount($account->id);

        try {
            $this->personalDataSource()->eraseFor($subject);
            $this->fail('Never a default period.');
        } catch (RetentionPolicyUnavailableException) {
        }

        $erasure = $this->app->make(PersonalDataReaderInterface::class)->eraseFor($subject);

        $this->assertFalse($erasure->isRead());
        $this->assertSame(['transparency.board-positions'], $erasure->failedSources);
        $this->assertSame($account->id, $entry->refresh()->user_id);
        $this->assertSame('Ana Escrita', $entry->display_name);
    }

    /**
     * Switched off on purpose is not a failure: the names stay with no day to tell, whatever their dates
     */
    public function test_a_period_switched_off_keeps_every_name_without_an_end(): void
    {
        $this->bindPolicy(FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::FormerMembers));
        $account = UserModel::factory()->create();
        $held = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $longOver = $this->boardMember('Vocalía', 'Ana Escrita', ['user_id' => $account->id, 'starts_on' => '2010-01-01', 'ends_on' => '2012-01-01']);

        $erasure = $this->eraseAccount($account);

        $this->assertTrue($erasure->isRetainedIndefinitely());
        $this->assertSame(
            'La asociación conserva el historial de su junta y ha decidido guardar sin fecha de fin el nombre de quienes tienen o han tenido un cargo. Si quieres que se borre el tuyo, pídeselo a la asociación.',
            $erasure->retentionReason,
        );
        $this->assertKept($held, 'Ana Escrita');
        $this->assertKept($longOver, 'Ana Escrita');
        $this->assertSame(PersonalDataErasureOutcome::Erased, $this->eraseAccount($account)->outcome);
    }

    public function test_a_period_switched_off_keeps_nothing_when_no_name_is_left(): void
    {
        $this->bindPolicy(FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::FormerMembers));
        $account = UserModel::factory()->create();
        $entry = $this->boardMember('Vocalía', 'Ana Escrita', ['user_id' => $account->id, 'ends_on' => '2012-01-01', 'starts_on' => '2010-01-01']);
        BoardMemberModel::query()->whereKey($entry->id)->update(['display_name' => null]);

        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $this->eraseAccount($account)->outcome);
        $this->assertNameErased($entry);
    }

    public function test_an_account_without_positions_never_depends_on_the_period(): void
    {
        $this->bindPolicy(FakeRetentionPolicy::failing());

        $this->assertSame(PersonalDataErasureOutcome::Erased, $this->eraseAccount(UserModel::factory()->create())->outcome);
    }

    public function test_erasing_never_counts_as_a_change_members_read(): void
    {
        $account = UserModel::factory()->create();
        $current = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $expired = $this->boardMember('Vocalía', 'Ana Escrita', ['user_id' => $account->id, 'starts_on' => '2010-01-01', 'ends_on' => '2012-01-01']);
        $before = [$current->refresh()->visible_changed_at, $expired->refresh()->visible_changed_at];
        $this->travel(3)->days();

        $this->eraseAccount($account);

        $this->assertEquals($before, [$current->refresh()->visible_changed_at, $expired->refresh()->visible_changed_at]);
    }

    private function eraseAccount(UserModel $account): PersonalDataErasureDTO
    {
        return $this->erase(PersonalDataSubject::forAccount($account->id));
    }

    private function erase(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        return DB::transaction(fn (): PersonalDataErasureDTO => $this->personalDataSource()->eraseFor($subject));
    }

    private function bindPolicy(RetentionPolicyInterface $policy): void
    {
        $this->app->instance(RetentionPolicyInterface::class, $policy);
    }

    private function assertKept(BoardMemberModel $entry, string $name): void
    {
        $entry->refresh();
        $this->assertNull($entry->user_id);
        $this->assertSame($name, $entry->display_name);
        $this->assertTrue($entry->name_erasure_pending);
    }

    private function assertNameErased(BoardMemberModel $entry): void
    {
        $entry->refresh();
        $this->assertNull($entry->user_id);
        $this->assertNull($entry->display_name);
        $this->assertFalse($entry->name_erasure_pending);
    }
}
