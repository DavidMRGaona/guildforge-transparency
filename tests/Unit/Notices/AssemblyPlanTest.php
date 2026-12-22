<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Unit\Notices;

use DateTimeImmutable;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyNoticeKind;
use Modules\Transparency\Domain\Enums\AssemblyPlanField;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Notices\AssemblyPlan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What members have to be told, from the assembly as they last heard of it to how it is now.
 */
final class AssemblyPlanTest extends TestCase
{
    /**
     * @return iterable<string, array{?AssemblyStatus, AssemblyStatus, ?AssemblyNoticeKind}>
     */
    public static function statuses(): iterable
    {
        yield 'called for the first time' => [null, AssemblyStatus::Called, AssemblyNoticeKind::Called];
        yield 'called and cancelled before anybody heard' => [null, AssemblyStatus::Cancelled, null];
        yield 'written down once held' => [null, AssemblyStatus::Held, null];
        yield 'cancelled' => [AssemblyStatus::Called, AssemblyStatus::Cancelled, AssemblyNoticeKind::Cancelled];
        yield 'unchanged' => [AssemblyStatus::Called, AssemblyStatus::Called, null];
        yield 'held' => [AssemblyStatus::Called, AssemblyStatus::Held, null];
        yield 'called again' => [AssemblyStatus::Cancelled, AssemblyStatus::Called, AssemblyNoticeKind::Called];
        yield 'still cancelled' => [AssemblyStatus::Cancelled, AssemblyStatus::Cancelled, null];
    }

    #[DataProvider('statuses')]
    public function test_the_notice_follows_the_status(?AssemblyStatus $announced, AssemblyStatus $now, ?AssemblyNoticeKind $expected): void
    {
        $before = $announced instanceof AssemblyStatus ? $this->plan(status: $announced) : null;

        $this->assertSame($expected, $this->plan(status: $now)->noticeSince($before));
    }

    public function test_date_place_and_link_are_changes_listed_in_that_order(): void
    {
        $before = $this->plan();
        $after = $this->plan(heldAt: '2027-03-02 18:00:00', place: 'Biblioteca', onlineUrl: 'https://meet.example.org/a');

        $this->assertSame(AssemblyNoticeKind::Changed, $after->noticeSince($before));
        $this->assertSame([AssemblyPlanField::HeldAt, AssemblyPlanField::Place, AssemblyPlanField::OnlineUrl], $after->changesFrom($before));
    }

    public function test_seconds_and_the_kind_are_no_change(): void
    {
        $after = new AssemblyPlan(AssemblyKind::Extraordinary, new DateTimeImmutable('2027-03-01 18:00:59'), 'Local social', null, AssemblyStatus::Called);

        $this->assertNull($after->noticeSince($this->plan()));
    }

    public function test_one_cancelled_while_its_date_changed_is_only_cancelled(): void
    {
        $this->assertSame(
            AssemblyNoticeKind::Cancelled,
            $this->plan(heldAt: '2027-04-01 18:00:00', status: AssemblyStatus::Cancelled)->noticeSince($this->plan()),
        );
    }

    private function plan(string $heldAt = '2027-03-01 18:00:00', ?string $place = 'Local social', ?string $onlineUrl = null, AssemblyStatus $status = AssemblyStatus::Called): AssemblyPlan
    {
        return new AssemblyPlan(AssemblyKind::Ordinary, new DateTimeImmutable($heldAt), $place, $onlineUrl, $status);
    }
}
