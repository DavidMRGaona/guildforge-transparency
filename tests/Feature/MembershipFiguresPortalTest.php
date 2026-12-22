<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Association\Fees\DTOs\CurrentFeeDTO;
use App\Application\Authorization\Services\AssociationMemberCountInterface;
use App\Domain\Association\Fees\FeePeriod;
use App\Domain\Authorization\Enums\AssociationMemberCountSource;
use App\Domain\Authorization\Exceptions\AssociationMemberCountUnavailableException;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use RuntimeException;
use Tests\Support\Association\Fees\FakesFeeSchedule;
use Tests\Support\Authorization\FakeAssociationMemberCount;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Socios en cifras» in `/transparencia`: how many members there are and the fees in force, both
 * from the core's contracts. Each stands on its own: the one that cannot be told is left out, and a
 * failure is never shown as a zero.
 */
final class MembershipFiguresPortalTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use FakesFeeSchedule;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    public function test_it_shows_the_members_with_their_source_and_the_fees_in_force_as_of_today(): void
    {
        // 23:30 UTC is already the next day in Madrid
        $this->travelTo(Carbon::parse('2027-03-10 23:30:00', 'UTC'));
        $this->bindCount(FakeAssociationMemberCount::counted(87, AssociationMemberCountSource::Register));
        $this->fakeFeeSchedule([
            new CurrentFeeDTO('Cuota ordinaria', 2550, 'EUR', FeePeriod::CalendarYear),
            new CurrentFeeDTO('Cuota reducida', 1000, 'USD', FeePeriod::Monthly, 'Estudiante'),
        ]);

        $this->actingAs($this->member())->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->where('figures', [
                'asOf' => '2027-03-11',
                'members' => ['count' => 87, 'source' => 'register'],
                'fees' => [
                    ['label' => 'Cuota ordinaria', 'amountCents' => 2550, 'currency' => 'EUR', 'period' => FeePeriod::CalendarYear->label(), 'memberType' => null],
                    ['label' => 'Cuota reducida', 'amountCents' => 1000, 'currency' => 'USD', 'period' => FeePeriod::Monthly->label(), 'memberType' => 'Estudiante'],
                ],
            ])
            // They are today's, not «last updated on»
            ->missing('updates.figures'));
    }

    public function test_a_count_from_the_role_says_so_and_a_real_zero_is_kept(): void
    {
        $this->withoutFeeSchedule();
        $this->bindCount(FakeAssociationMemberCount::counted(0, AssociationMemberCountSource::Role));

        $this->actingAs($this->member())->get('/transparencia')->assertInertia(fn (Assert $page): Assert => $page
            ->where('figures.members', ['count' => 0, 'source' => 'role'])
            ->where('figures.fees', []));
    }

    public function test_a_count_that_fails_leaves_the_fees_and_never_a_zero(): void
    {
        $this->fakeFeeSchedule([new CurrentFeeDTO('Cuota ordinaria', 0, 'EUR', FeePeriod::OneOff)]);
        $this->bindCount(FakeAssociationMemberCount::failing(AssociationMemberCountUnavailableException::providerFailed()));

        $this->actingAs($this->member())->get('/transparencia')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('figures.members', null)
                ->has('figures.fees', 1)
                ->where('figures.fees.0.amountCents', 0));
    }

    public function test_fees_that_cannot_be_read_leave_the_count(): void
    {
        $this->fakeFeeSchedule(failure: new RuntimeException('fees unreadable'));
        $this->bindCount(FakeAssociationMemberCount::counted(12));

        $this->actingAs($this->member())->get('/transparencia')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where('figures.members.count', 12)->where('figures.fees', []));
    }

    public function test_with_nothing_to_tell_there_is_no_block(): void
    {
        $this->fakeFeeSchedule([]);
        $this->bindCount(FakeAssociationMemberCount::notConfigured());

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->missing('figures'));

        $this->withoutFeeSchedule();
        $this->bindCount(FakeAssociationMemberCount::failing(AssociationMemberCountUnavailableException::membersUnreadable()));

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->missing('figures'));
    }

    private function bindCount(FakeAssociationMemberCount $count): void
    {
        $this->app->instance(AssociationMemberCountInterface::class, $count);
    }
}
