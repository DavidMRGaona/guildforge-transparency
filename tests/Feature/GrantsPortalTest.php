<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Application\DTOs\PortalGrantDTO;
use Modules\Transparency\Application\Services\PublishedGrantsInterface;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesGrants;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Time\UsesUtcStorage;

/**
 * The «Subvenciones y ayudas públicas» block of `/transparencia`: by year, newest first, with the
 * totals of each year in exact cents; the resolution is linked only while that document is
 * published; without grants there is nothing.
 */
final class GrantsPortalTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesGrants;
    use CreatesTransparencyDocuments;
    use UsesUtcStorage;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    public function test_without_grants_the_block_is_empty(): void
    {
        $this->actingAs($this->member())->get('/transparencia')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where('grants', []));
    }

    public function test_the_years_come_newest_first_with_their_totals(): void
    {
        $this->grant('Diputación', 2023, 50000);
        $this->grant('Ayuntamiento', 2025, 100050, ['received_cents' => 80000]);
        $this->grant('Ministerio', 2025, 200025, ['received_cents' => 1]);
        $this->grant('Gobierno regional', 2024, 33333);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('grants', 3)
                ->where('grants.0.year', 2025)
                ->where('grants.0.awardedCents', 300075)
                ->where('grants.0.receivedCents', 80001)
                ->where('grants.1.year', 2024)
                ->where('grants.1.awardedCents', 33333)
                ->where('grants.2.year', 2023)
                ->where('grants.2.awardedCents', 50000));
    }

    public function test_a_year_with_nothing_received_has_no_received_total_rather_than_zero(): void
    {
        $this->grant('Ayuntamiento', 2025, 100000);
        $this->grant('Ministerio', 2025, 50000);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('grants.0.awardedCents', 150000)
                ->where('grants.0.receivedCents', null)
                ->where('grants.0.grants.0.receivedCents', null));
    }

    public function test_a_received_total_of_zero_is_kept_when_something_was_recorded(): void
    {
        $this->grant('Ayuntamiento', 2025, 100000, ['received_cents' => 0]);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('grants.0.receivedCents', 0));
    }

    public function test_totals_are_exact_where_floats_would_drift(): void
    {
        // 0.1 + 0.2 style sums: 1999 + 1999 + 1999 cents is exactly 5997
        foreach (['A', 'B', 'C'] as $grantor) {
            $this->grant($grantor, 2025, 1999, ['received_cents' => 29]);
        }

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('grants.0.awardedCents', 5997)
                ->where('grants.0.receivedCents', 87));
    }

    public function test_within_a_year_the_largest_grant_comes_first(): void
    {
        $this->grant('Pequeña', 2025, 1000);
        $this->grant('Grande', 2025, 9000);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('grants.0.grants.0.grantor', 'Grande')
                ->where('grants.0.grants.1.grantor', 'Pequeña'));
    }

    public function test_the_resolution_is_linked_only_when_its_document_is_published(): void
    {
        $published = $this->document(['status' => DocumentStatus::Published->value]);
        $draft = $this->document(['status' => DocumentStatus::Draft->value]);
        $this->grant('Con resolución', 2025, 3000, ['resolution_document_id' => $published->id]);
        $this->grant('Con borrador', 2025, 2000, ['resolution_document_id' => $draft->id]);
        $this->grant('Sin resolución', 2025, 1000);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('grants.0.grants.0.resolutionUrl', '/transparencia/documentos/'.$published->id)
                ->where('grants.0.grants.1.resolutionUrl', null)
                ->where('grants.0.grants.2.resolutionUrl', null));
    }

    public function test_a_resolution_that_is_unpublished_later_loses_its_link(): void
    {
        $document = $this->document(['status' => DocumentStatus::Published->value]);
        $this->grant('Ayuntamiento', 2025, 3000, ['resolution_document_id' => $document->id]);
        $document->update(['status' => DocumentStatus::Draft->value]);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('grants.0.grants.0.resolutionUrl', null));
    }

    public function test_the_linked_resolution_can_be_downloaded_by_a_member_but_a_draft_cannot(): void
    {
        $published = $this->document(['status' => DocumentStatus::Published->value]);
        $draft = $this->document(['status' => DocumentStatus::Draft->value]);
        $member = $this->member();

        $this->actingAs($member)->get('/transparencia/documentos/'.$published->id)->assertOk();
        $this->actingAs($member)->get('/transparencia/documentos/'.$draft->id)->assertNotFound();
    }

    public function test_the_payload_carries_no_account_data_or_store_address(): void
    {
        $document = $this->document();
        $this->grant('Ayuntamiento', 2025, 3000, ['resolution_document_id' => $document->id]);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('grants.0.grants.0', fn ($grant): bool => array_keys($grant->toArray()) === ['id', 'grantor', 'purpose', 'awardedCents', 'receivedCents', 'returnedCents', 'amountsAsOf', 'receivedApart', 'resolutionUrl']
                    && ! str_contains(json_encode($grant) ?: '', 'cloudinary')
                    && ! str_contains(json_encode($grant) ?: '', $document->file_path)));
    }

    public function test_what_was_given_back_is_told_only_when_something_was(): void
    {
        $this->grant('Sin decir', 2025, 3000);
        $this->grant('Nada', 2025, 2000, ['returned_cents' => 0]);
        $this->grant('Algo', 2025, 1000, ['received_cents' => 1000, 'returned_cents' => 250]);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('grants.0.grants.0.returnedCents', null)
                ->where('grants.0.grants.1.returnedCents', null)
                ->where('grants.0.grants.2.returnedCents', 250)
                ->where('grants.0.receivedCents', 1000));
        $this->assertSame([null, null, 250], array_map(static fn (PortalGrantDTO $grant): ?int => $grant->returnedCents, $this->grants()->publicYears()[0]->grants), 'Visitors too');
    }

    /** Members and visitors alike: the treasury may be off, or gone */
    public function test_amounts_of_a_treasury_that_does_not_answer_for_a_day_say_the_day_they_are_of(): void
    {
        $this->useUtcStorage();
        // The next day already in the display zone
        $this->travelTo('2027-04-10 23:30:00');
        $this->grant('A mano', 2025, 3000);
        $this->grant('De la tesorería', 2025, 2000)->forceFill(['source_module' => 'treasury', 'source_grant_id' => 'g-1', 'source_read_at' => now()])->save();

        foreach (['2027-04-10 23:30:00' => null, '2027-04-11 23:30:00' => null, '2027-04-11 23:30:01' => '2027-04-11'] as $now => $day) {
            $this->travelTo($now);

            foreach ([$this->grants()->years(), $this->grants()->publicYears()] as $years) {
                $this->assertSame([null, $day], array_map(static fn (PortalGrantDTO $grant): ?string => $grant->amountsAsOf, $years[0]->grants), $now);
            }
        }
    }

    /** What somebody wrote yesterday is not of the last day the treasury was read */
    public function test_the_day_is_not_that_of_what_was_received_when_somebody_wrote_it(): void
    {
        $this->travelTo('2027-04-10 12:00:00');
        $follows = ['source_module' => 'treasury', 'source_read_at' => now()];
        $this->grant('Todo de la tesorería', 2025, 3000, ['received_cents' => 1000])->forceFill(['source_grant_id' => 'g-1', ...$follows])->save();
        $this->grant('Cobrado a mano', 2025, 2000, ['received_cents' => 1000, 'received_by_hand' => true])->forceFill(['source_grant_id' => 'g-2', ...$follows])->save();
        $this->grant('Cobrado sin decir', 2025, 1000, ['received_by_hand' => true])->forceFill(['source_grant_id' => 'g-3', ...$follows])->save();
        $apart = static fn (array $years): array => array_map(static fn (PortalGrantDTO $grant): bool => $grant->receivedApart, $years[0]->grants);

        $this->assertSame([false, false, false], $apart($this->grants()->years()), 'Without a day there is nothing to tell apart');
        $this->travelTo('2027-09-01 12:00:00');
        $this->assertSame([false, true, false], $apart($this->grants()->years()));
        $this->assertSame([false, true, false], $apart($this->grants()->publicYears()));
    }

    public function test_only_members_see_the_grants(): void
    {
        $this->grant('Ayuntamiento', 2025, 3000);

        $this->actingAs(UserModel::factory()->create())->get('/transparencia')->assertForbidden();
    }

    private function grants(): PublishedGrantsInterface
    {
        return app(PublishedGrantsInterface::class);
    }
}
