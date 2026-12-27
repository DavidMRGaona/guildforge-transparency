<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Application\Association\Grants\DTOs\ReceivedGrantDTO;
use App\Application\Association\Grants\Enums\ReceivedGrantsOutcome;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Modules\Transparency\Application\DTOs\GrantTextsDTO;
use Modules\Transparency\Application\DTOs\ReceivedByHandDTO;
use Modules\Transparency\Application\DTOs\ReceivedSeenDTO;
use Modules\Transparency\Application\Services\FollowedGrantsInterface;
use Modules\Transparency\Application\Services\PublishedGrantsInterface;
use Modules\Transparency\Domain\Enums\GrantFollowRefusal;
use Modules\Transparency\Domain\Exceptions\GrantFollowRefusedException;
use Modules\Transparency\Infrastructure\Console\RefreshGrantsCommand;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;
use Modules\Transparency\Tests\Support\CreatesGrants;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Association\Grants\FakeReceivedGrantsProvider;
use Tests\Support\Association\Grants\FakesReceivedGrants;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The grants of the portal that follow one of the treasury (transparency#82): chosen one by one,
 * with the words of whoever chose them and the amounts of the books, and never lost by a failure.
 */
final class FollowedGrantsTest extends ModuleTestCase
{
    use CreatesGrants;
    use FakesReceivedGrants;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private FakeReceivedGrantsProvider $treasury;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-04-10 10:00:00');
        // The console commands of a module registered after the application boots are not found by name
        Artisan::registerCommand($this->app->make(RefreshGrantsCommand::class));
        $this->treasury = $this->fakeReceivedGrants([$this->received('g-1'), $this->received('g-2', reference: 'Ayudas 2027')]);
    }

    public function test_nothing_of_the_treasury_is_shown_until_somebody_adds_it(): void
    {
        $this->assertSame(['g-1', 'g-2'], $this->offered());
        $this->grants()->refresh();

        $this->assertSame(0, GrantModel::query()->count());
        $this->assertSame([], app(PublishedGrantsInterface::class)->years());
    }

    public function test_one_added_has_the_words_given_and_the_amounts_of_the_treasury(): void
    {
        $this->grants()->add('g-1', new GrantTextsDTO('Ayuntamiento (Juventud)', 'Torneo juvenil', 2026));

        $grant = GrantModel::query()->sole();
        $this->assertSame(['Ayuntamiento (Juventud)', 'Torneo juvenil', 2026], [$grant->grantor, $grant->purpose, $grant->year]);
        $this->assertSame([300_000, 200_000, 5_000], [$grant->awarded_cents, $grant->received_cents, $grant->returned_cents]);
        $this->assertTrue($grant->followsTreasury());
        $this->assertSame('2027-04-10 10:00:00', $grant->source_read_at?->format('Y-m-d H:i:s'));
        $this->assertSame(['g-2'], $this->offered(), 'One already in the portal is not offered again');
    }

    public function test_one_written_by_hand_keeps_its_words_and_takes_the_amounts(): void
    {
        $manual = $this->grant('Ayto.', 2025, 100_000, ['purpose' => 'Mi texto']);

        $this->grants()->link($manual->id, 'g-1', $this->seen($manual->received_cents));

        $manual->refresh();
        $this->assertSame(['Ayto.', 'Mi texto', 2025], [$manual->grantor, $manual->purpose, $manual->year]);
        $this->assertSame([300_000, 200_000, 5_000], [$manual->awarded_cents, $manual->received_cents, $manual->returned_cents]);
        $this->assertSame(1, GrantModel::query()->count());
    }

    public function test_one_of_the_treasury_is_never_in_the_portal_twice(): void
    {
        $manual = $this->grant('Ayto.', 2025, 100_000);
        $this->grants()->add('g-1', $this->texts());

        $this->assertRefused(GrantFollowRefusal::AlreadyFollowed, fn () => $this->grants()->add('g-1', $this->texts()));
        $this->assertRefused(GrantFollowRefusal::AlreadyFollowed, fn () => $this->grants()->link($manual->id, 'g-1', $this->seen($manual->received_cents)));
        $this->assertSame(100_000, $manual->refresh()->awarded_cents);
        $this->assertSame(2, GrantModel::query()->count());
    }

    public function test_what_cannot_be_followed_is_refused_and_changes_nothing(): void
    {
        $this->grants()->add('g-1', $this->texts());
        $followed = GrantModel::query()->sole();

        $this->assertRefused(GrantFollowRefusal::NotOffered, fn () => $this->grants()->add('g-9', $this->texts()));
        // It already follows another one
        $this->assertRefused(GrantFollowRefusal::RecordChanged, fn () => $this->grants()->link($followed->id, 'g-2', $this->seen($followed->received_cents)));
        $this->assertRefused(GrantFollowRefusal::RecordChanged, fn () => $this->grants()->link('0193c1f0-0000-7000-8000-00000000abcd', 'g-2', $this->seen(null)));

        $this->treasury->failure = new RuntimeException('down');
        $this->forgetWhatWasRead();
        $this->assertRefused(GrantFollowRefusal::Unreadable, fn () => $this->grants()->add('g-2', $this->texts()));
        $this->assertSame(1, GrantModel::query()->count());
    }

    public function test_the_amounts_follow_the_treasury_and_the_words_do_not(): void
    {
        $this->grants()->add('g-1', $this->texts());
        $this->travelTo('2027-05-02 08:00:00');
        // More came in than was awarded, and nothing of what the form asks for: it is told all the same
        $this->treasury->grants = [$this->received('g-1', grantor: 'Otro nombre', purpose: 'Para Ana García', received: 310_000, returned: 0)];

        $this->refreshAsScheduled();

        $grant = GrantModel::query()->sole();
        $this->assertSame([300_000, 310_000, 0], [$grant->awarded_cents, $grant->received_cents, $grant->returned_cents]);
        $this->assertSame(['Ayuntamiento', 'Torneo juvenil', 2027], [$grant->grantor, $grant->purpose, $grant->year]);
        $this->assertSame('2027-05-02 08:00:00', $grant->visible_changed_at?->format('Y-m-d H:i:s'));
    }

    /** Nobody may have told the treasury what came in before it was used */
    public function test_what_was_received_may_be_written_by_hand_and_the_rest_goes_on_following(): void
    {
        $this->treasury->grants = [$this->received('g-1', received: 0), $this->received('g-2', received: 0)];
        $manual = $this->grant('Ayto.', 2025, 100_000, ['received_cents' => 90_000]);
        $this->grants()->add('g-1', $this->texts(), new ReceivedByHandDTO(null));
        $this->grants()->link($manual->id, 'g-2', $this->seen(90_000, 0), new ReceivedByHandDTO(90_000));
        $added = GrantModel::query()->where('source_grant_id', 'g-1')->sole();
        $this->assertSame([300_000, null, 5_000], [$added->awarded_cents, $added->received_cents, $added->returned_cents]);

        $this->treasury->grants = [$this->received('g-1', received: 10_000, returned: 7_000), $this->received('g-2', received: 10_000, returned: 7_000)];
        $this->refreshAsScheduled();

        $this->assertSame([null, 7_000], [$added->refresh()->received_cents, $added->returned_cents], 'Nothing is said of it');
        $this->assertSame([300_000, 90_000, 7_000], [$manual->refresh()->awarded_cents, $manual->received_cents, $manual->returned_cents]);

        $this->grants()->unlink($manual->id, withdrawnSeen: false);
        $this->grants()->link($manual->id, 'g-2', $this->seen(90_000, 10_000));
        $this->assertSame(10_000, $manual->refresh()->received_cents, 'Following it again starts anew');
    }

    /** Somebody wrote it while the dialog was open: it is not lost to a nothing of the treasury */
    public function test_what_was_received_is_not_replaced_when_it_is_not_what_was_seen(): void
    {
        $manual = $this->grant('Ayto.', 2025, 300_000, ['received_cents' => 100_000]);

        foreach ([null, new ReceivedByHandDTO(50_000)] as $received) {
            $this->assertRefused(GrantFollowRefusal::RecordChanged, fn () => $this->grants()->link($manual->id, 'g-1', $this->seen(null), $received));
        }

        $this->assertSame([100_000, null], [$manual->refresh()->received_cents, $manual->source_module]);
    }

    /** The dialog said that nothing was lost, and now something would be */
    public function test_what_was_received_is_not_lost_to_a_treasury_that_says_less_than_was_seen(): void
    {
        $this->treasury->grants = [$this->received('g-1', received: 0), $this->received('g-2', received: 95_000)];
        $manual = $this->grant('Ayto.', 2025, 300_000, ['received_cents' => 90_000]);

        $this->assertRefused(GrantFollowRefusal::ReceivesLess, fn () => $this->grants()->link($manual->id, 'g-1', $this->seen(90_000, 100_000)));
        $this->assertSame([90_000, null], [$manual->refresh()->received_cents, $manual->source_module]);

        // Less than was seen, and still nothing lost
        $this->grants()->link($manual->id, 'g-2', $this->seen(90_000, 100_000));
        $this->assertSame(95_000, $manual->refresh()->received_cents);
        // Lost knowing it
        $this->grants()->unlink($manual->id, withdrawnSeen: false);
        $this->grants()->link($manual->id, 'g-1', $this->seen(95_000, 0));
        $this->assertSame(0, $manual->refresh()->received_cents);
    }

    /** Only a figure lower than the one seen, or than the one written when none was seen, needs asking again */
    #[DataProvider('figuresOfTheTreasury')]
    public function test_it_is_linked_unless_the_treasury_says_less_than_was_seen(?int $written, ?int $seen, int $now, bool $linked): void
    {
        $this->treasury->grants = [$this->received('g-1', received: $now)];
        $manual = $this->grant('Ayto.', 2025, 300_000, ['received_cents' => $written]);
        $link = fn () => $this->grants()->link($manual->id, 'g-1', new ReceivedSeenDTO($written, $seen));

        $linked ? $link() : $this->assertRefused(GrantFollowRefusal::ReceivesLess, $link);

        $this->assertSame([$linked ? $now : $written, $linked], [$manual->refresh()->received_cents, $manual->followsTreasury()]);
    }

    /**
     * @return array<string, array{?int, ?int, int, bool}> written here, seen of the treasury, what it says now, whether it is linked
     */
    public static function figuresOfTheTreasury(): array
    {
        return [
            'more than was seen' => [90_000, 50_000, 60_000, true],
            'the same as was seen' => [90_000, 50_000, 50_000, true],
            'one cent less than was seen' => [90_000, 50_000, 49_999, false],
            'none was seen and it says less' => [90_000, null, 89_999, false],
            'none was seen and it says the same' => [90_000, null, 90_000, true],
            'less than was seen, down to what is written' => [90_000, 100_000, 90_000, true],
            'less than was seen, with nothing written to lose' => [null, 100_000, 0, true],
        ];
    }

    /** What is written by hand is kept whatever the treasury says */
    public function test_what_is_written_by_hand_is_linked_though_the_treasury_says_less_than_was_seen(): void
    {
        $this->treasury->grants = [$this->received('g-1', received: 0)];
        $manual = $this->grant('Ayto.', 2025, 300_000, ['received_cents' => 90_000]);

        $this->grants()->link($manual->id, 'g-1', $this->seen(90_000, 50_000), new ReceivedByHandDTO(90_000));

        $this->assertSame([90_000, true], [$manual->refresh()->received_cents, $manual->received_by_hand]);
    }

    /** Taking it back would show it again, and nobody was told */
    public function test_one_withdrawn_meanwhile_is_not_shown_again_unawares(): void
    {
        $this->grants()->add('g-1', $this->texts());
        $grant = GrantModel::query()->sole();
        $this->treasury->grants = [];
        $this->refreshAsScheduled();

        $this->assertRefused(GrantFollowRefusal::RecordChanged, fn () => $this->grants()->unlink($grant->id, withdrawnSeen: false));

        $this->assertTrue($grant->refresh()->followsTreasury());
        $this->assertSame([], app(PublishedGrantsInterface::class)->years());
    }

    public function test_it_says_that_it_was_updated_only_when_something_is_read_differently(): void
    {
        $this->treasury->grants = [$this->received('g-1', received: 50_000, returned: 0)];
        $manual = $this->grant('Ayuntamiento', 2027, 300_000, ['received_cents' => 50_000]);
        $day = static fn (): ?string => $manual->refresh()->visible_changed_at?->format('Y-m-d');

        $this->travelTo('2027-05-02 08:00:00');
        $this->grants()->link($manual->id, 'g-1', $this->seen(50_000, 50_000));
        $this->assertSame('2027-04-10', $day(), 'Nothing given back reads as before');

        $this->treasury->grants = [];
        $this->travelTo('2027-05-03 08:00:00');
        $this->refreshAsScheduled();
        $this->treasury->grants = [$this->received('g-1', received: 50_000, returned: 0)];
        $this->travelTo('2027-05-04 08:00:00');
        $this->refreshAsScheduled();
        $this->assertSame('2027-05-04', $day(), 'It is in the portal again');
    }

    public function test_reading_the_same_again_is_noted_without_saying_that_it_was_updated(): void
    {
        $this->grants()->add('g-1', $this->texts());
        $this->travelTo('2027-05-02 08:00:00');

        $this->refreshAsScheduled();

        $grant = GrantModel::query()->sole();
        $this->assertSame('2027-05-02 08:00:00', $grant->source_read_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2027-04-10 10:00:00', $grant->visible_changed_at?->format('Y-m-d H:i:s'));
    }

    public function test_when_the_treasury_does_not_answer_everything_stays_as_it_was(): void
    {
        $this->grants()->add('g-1', $this->texts());
        $this->grant('Ministerio', 2024, 50_000);
        $before = GrantModel::query()->orderBy('id')->get()->toArray();
        $answers = [
            [ReceivedGrantsOutcome::Unavailable, fn () => $this->treasury->failure = new RuntimeException('down')],
            [ReceivedGrantsOutcome::NotOffered, $this->withoutReceivedGrants(...)],
            // Whoever answers now is another module: that this one is not in its list says nothing
            [ReceivedGrantsOutcome::Read, fn () => $this->fakeReceivedGrants([], module: 'other-treasury')],
        ];
        $this->travelTo('2027-05-02 08:00:00');

        foreach ($answers as [$outcome, $answer]) {
            $answer();
            $this->forgetWhatWasRead();

            $this->assertSame($outcome, $this->grants()->refresh()->outcome);
            $this->assertSame($before, GrantModel::query()->orderBy('id')->get()->toArray(), $outcome->value);
            $this->assertCount(2, app(PublishedGrantsInterface::class)->years());
        }
    }

    public function test_one_the_treasury_no_longer_gives_leaves_the_portal_and_comes_back_with_it(): void
    {
        $this->grants()->add('g-1', $this->texts());
        $this->grants()->add('g-2', $this->texts());
        $this->treasury->grants = [$this->received('g-2')];

        $this->refreshAsScheduled();

        $this->assertSame(1, GrantModel::query()->whereNotNull('source_withdrawn_at')->count());
        foreach ([app(PublishedGrantsInterface::class)->years(), app(PublishedGrantsInterface::class)->publicYears()] as $years) {
            $this->assertCount(1, $years[0]->grants);
            $this->assertSame(300_000, $years[0]->awardedCents, 'Nor does it count in the total');
        }

        $this->treasury->grants[] = $this->received('g-1');
        $this->refreshAsScheduled();

        $this->assertSame(0, GrantModel::query()->whereNotNull('source_withdrawn_at')->count());
        $this->assertCount(2, app(PublishedGrantsInterface::class)->years()[0]->grants);
    }

    public function test_one_taken_back_to_be_written_by_hand_keeps_its_amounts_and_is_offered_again(): void
    {
        $this->grants()->add('g-1', $this->texts());
        $grant = GrantModel::query()->sole();
        $this->treasury->grants = [];
        $this->refreshAsScheduled();

        $this->grants()->unlink($grant->id, withdrawnSeen: true);

        $grant->refresh();
        $this->assertFalse($grant->followsTreasury());
        $this->assertSame([300_000, 200_000, 5_000], [$grant->awarded_cents, $grant->received_cents, $grant->returned_cents]);
        $this->assertNull($grant->source_withdrawn_at, 'It is shown again: it is whoever keeps the portal who says so now');
        $this->treasury->grants = [$this->received('g-1', received: 0)];
        $this->refreshAsScheduled();
        $this->assertSame(200_000, $grant->refresh()->received_cents);
        $this->assertSame(['g-1'], $this->offered());
    }

    /** With any broken module the core cannot tell whether somebody keeps grants */
    public function test_it_can_be_taken_back_whatever_the_treasury_answers(): void
    {
        $this->grants()->add('g-1', $this->texts());
        $this->treasury->failure = new RuntimeException('down');
        $this->forgetWhatWasRead();

        $this->grants()->unlink(GrantModel::query()->sole()->id, withdrawnSeen: false);

        $this->assertFalse(GrantModel::query()->sole()->followsTreasury());
    }

    public function test_one_written_by_hand_that_may_be_the_same_is_found(): void
    {
        $sameAmount = $this->grant('Otro organismo', 2020, 300_000, ['purpose' => 'Mismo importe']);
        $sameYear = $this->grant('  AYUNTAMIENTO', 2027, 1_000, ['purpose' => 'Mismo organismo y año']);
        $this->grant('Ayuntamiento', 2026, 1_000, ['purpose' => 'Otro año']);
        $this->grants()->add('g-2', $this->texts());

        $similar = $this->grants()->similarTo('g-1');

        $this->assertEqualsCanonicalizing(
            [$sameAmount->purpose.' (2020)', $sameYear->purpose.' (2027)'],
            $similar,
            'Those that already follow another one are not the same',
        );
    }

    public function test_the_command_says_when_it_could_not_read_and_runs_every_hour(): void
    {
        $this->artisanCommand('transparency:refresh-grants')->assertSuccessful()->run();
        $this->assertSame(0, $this->treasury->calls, 'With none followed there is nothing to ask');

        $this->grants()->add('g-1', $this->texts());
        $this->treasury->failure = new RuntimeException('down');
        $this->forgetWhatWasRead();
        // The core warns of it once a day: a failure here would be an error of the site every hour
        $this->artisanCommand('transparency:refresh-grants')->expectsOutputToContain('could not be read')->assertSuccessful()->run();

        $this->withoutReceivedGrants();
        $this->forgetWhatWasRead();
        $this->artisanCommand('transparency:refresh-grants')->assertSuccessful()->run();

        $event = collect(Schedule::events())->first(static fn ($event): bool => str_contains((string) $event->command, 'transparency:refresh-grants'));
        $this->assertSame('0 * * * *', $event?->expression);
    }

    private function grants(): FollowedGrantsInterface
    {
        return app(FollowedGrantsInterface::class);
    }

    private function refreshAsScheduled(): void
    {
        $this->forgetWhatWasRead();
        $this->artisanCommand('transparency:refresh-grants')->assertSuccessful()->run();
    }

    /** What the treasury answers is asked once per request */
    private function forgetWhatWasRead(): void
    {
        $this->app->forgetScopedInstances();
    }

    /**
     * @return list<string>
     */
    private function offered(): array
    {
        $this->forgetWhatWasRead();

        return array_map(static fn (ReceivedGrantDTO $grant): string => $grant->id, $this->grants()->offers()->grants);
    }

    private function seen(?int $here, int $treasury = 200_000): ReceivedSeenDTO
    {
        return new ReceivedSeenDTO($here, $treasury);
    }

    private function texts(): GrantTextsDTO
    {
        return new GrantTextsDTO('Ayuntamiento', 'Torneo juvenil', 2027);
    }

    private function received(string $id, string $grantor = 'Ayuntamiento', string $reference = 'Ayudas a asociaciones 2027', ?string $purpose = null, int $received = 200_000, int $returned = 5_000): ReceivedGrantDTO
    {
        return new ReceivedGrantDTO($id, $grantor, $reference, $purpose, '2027-03-15', 300_000, $received, $returned);
    }

    private function assertRefused(GrantFollowRefusal $reason, Closure $do): void
    {
        try {
            $do();
        } catch (GrantFollowRefusedException $exception) {
            $this->assertSame($reason, $exception->reason);

            return;
        }

        $this->fail('It should have been refused.');
    }
}
