<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Application\Association\Grants\DTOs\ReceivedGrantDTO;
use Filament\Actions\Testing\TestAction;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\DTOs\GrantTextsDTO;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\FollowedGrantsInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Filament\Resources\GrantResource;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\CreateGrant;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\EditGrant;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\ListGrants;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyPermissions;
use Modules\Transparency\Tests\Support\CreatesGrants;
use RuntimeException;
use Tests\Support\Association\Grants\FakeReceivedGrantsProvider;
use Tests\Support\Association\Grants\FakesReceivedGrants;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Bringing grants of the treasury to «Asociación → Transparencia → Subvenciones»: one by one, read
 * by whoever publishes them, with amounts nobody types.
 */
final class FollowTreasuryActionsTest extends ModuleTestCase
{
    use ActsWithTransparencyPermissions;
    use CreatesGrants;
    use FakesReceivedGrants;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private FakeReceivedGrantsProvider $treasury;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-04-10 10:00:00');
        $this->treasury = $this->fakeReceivedGrants([$this->received('g-1', 'Premios del torneo')]);
        $this->registerOnAdminPanel([GrantResource::class]);
        $this->actingAs($this->userWith(TransparencyPermissions::MANAGE));
    }

    public function test_choosing_one_fills_the_form_for_somebody_to_read_and_saves_what_they_say(): void
    {
        $this->list()
            ->mountAction('addFromTreasury')
            ->fillForm(['grant' => 'g-1'])
            ->assertSchemaStateSet(['grantor' => 'Ayuntamiento', 'purpose' => 'Premios del torneo', 'year' => 2027])
            ->fillForm(['grantor' => 'Ayuntamiento (Juventud)', 'year' => 2026])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Subvención añadida al portal');

        $grant = GrantModel::query()->sole();
        $this->assertSame(['Ayuntamiento (Juventud)', 'Premios del torneo', 2026, 300_000], [$grant->grantor, $grant->purpose, $grant->year, $grant->awarded_cents]);
        $this->assertSame('g-1', $grant->source_grant_id);
    }

    /** The treasury takes longer texts than the portal, and none at all */
    public function test_a_purpose_missing_or_too_long_is_filled_with_the_call_it_is_of(): void
    {
        $this->treasury->grants = [$this->received('g-1'), $this->received('g-2', str_repeat('a', 251))];

        foreach (['g-1', 'g-2'] as $id) {
            $this->list()
                ->mountAction('addFromTreasury')
                ->fillForm(['grant' => $id])
                ->assertSchemaStateSet(['purpose' => 'Ayudas a asociaciones 2027']);
        }
    }

    public function test_the_words_are_checked_as_in_the_form(): void
    {
        $this->list()
            ->mountAction('addFromTreasury')
            ->fillForm(['grant' => 'g-1', 'grantor' => "\u{200B}", 'purpose' => '', 'year' => 2999])
            ->callMountedAction()
            ->assertHasFormErrors(['grantor', 'purpose', 'year']);

        $this->assertSame(0, GrantModel::query()->count());
    }

    public function test_making_it_public_asks_for_a_box(): void
    {
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(public: [PortalBlock::Grants]));

        $list = $this->list()->mountAction('addFromTreasury')->fillForm(['grant' => 'g-1'])->callMountedAction()->assertHasFormErrors(['public' => 'accepted']);
        $this->assertSame(0, GrantModel::query()->count());

        $list->fillForm(['public' => true])->callMountedAction()->assertHasNoFormErrors();
        $this->assertSame(1, GrantModel::query()->count());
    }

    public function test_one_that_may_be_there_already_is_told(): void
    {
        $this->grant('Otro nombre', 2025, 300_000, ['purpose' => 'La misma ayuda']);

        $this->list()
            ->mountAction('addFromTreasury')
            ->fillForm(['grant' => 'g-1'])
            ->assertMountedActionModalSee(['Puede que ya esté en el portal', 'La misma ayuda (2025)']);
    }

    public function test_one_written_by_hand_follows_the_treasury_from_its_row(): void
    {
        $manual = $this->grant('Ayto.', 2025, 100_000);

        $this->list()
            ->callAction(TestAction::make('linkToTreasury')->table($manual), data: ['grant' => 'g-1'])
            ->assertHasNoFormErrors()
            ->assertNotified('La subvención ya sigue a la tesorería');

        $this->assertSame(['Ayto.', 300_000, 'g-1'], [$manual->refresh()->grantor, $manual->awarded_cents, $manual->source_grant_id]);
        $this->assertTrue($this->rowAction('linkToTreasury', $manual));
        $this->assertFalse($this->rowAction('unlinkFromTreasury', $manual));
    }

    public function test_it_goes_back_to_being_written_by_hand_though_the_treasury_does_not_answer(): void
    {
        $grant = $this->followed();
        $this->treasury->failure = new RuntimeException('down');

        $this->list()->callAction(TestAction::make('unlinkFromTreasury')->table($grant))->assertNotified('Ahora se lleva a mano');

        $this->assertFalse($grant->refresh()->followsTreasury());
        $this->assertTrue($this->rowAction('unlinkFromTreasury', $grant));
    }

    /**
     * What the treasury says may not fit the form (more received than awarded), and the rest is
     * still edited; a forged amount is left out
     */
    public function test_the_amounts_of_one_that_follows_the_treasury_are_not_written_here(): void
    {
        $this->treasury->grants = [$this->received('g-1', received: 350_000)];
        $grant = $this->followed();

        Livewire::test(EditGrant::class, ['record' => $grant->getKey()])
            ->assertFormFieldDisabled('awarded_cents')
            ->assertFormFieldDisabled('received_cents')
            ->assertFormFieldDisabled('returned_cents')
            ->set('data.awarded_cents', '1,00')
            ->fillForm(['purpose' => 'Otro texto'])
            ->call('save')
            ->assertHasNoFormErrors();

        $grant->refresh();
        $this->assertSame(['Otro texto', 300_000, 350_000], [$grant->purpose, $grant->awarded_cents, $grant->received_cents]);
    }

    /** It is not known whether nothing came in, or it came in before the treasury was used */
    public function test_nothing_received_is_told_and_may_be_written_by_hand(): void
    {
        $this->treasury->grants = [$this->received('g-1', 'Premios', received: 0), $this->received('g-2', 'Mesas')];
        $this->list()->mountAction('addFromTreasury')->fillForm(['grant' => 'g-2'])->assertMountedActionModalDontSee('Revisa lo cobrado');

        $list = $this->list()
            ->mountAction('addFromTreasury')
            ->fillForm(['grant' => 'g-1'])
            ->assertMountedActionModalSee('Revisa lo cobrado')
            ->assertSchemaStateSet(['received_by_hand' => false])
            ->assertFormFieldHidden('received_cents')
            ->fillForm(['received_by_hand' => true, 'received_cents' => '3000,01'])
            ->callMountedAction()
            ->assertHasFormErrors(['received_cents']);
        $list->fillForm(['received_cents' => '1500'])->callMountedAction()->assertHasNoFormErrors();

        $grant = GrantModel::query()->sole();
        $this->assertSame([true, 150_000], [$grant->received_by_hand, $grant->received_cents]);
        $this->list()->assertSee('Importes de la tesorería, salvo lo cobrado');
    }

    public function test_linking_keeps_what_was_written_when_the_treasury_says_less(): void
    {
        $this->treasury->grants = [$this->received('g-1', received: 0), $this->received('g-2', received: 200_000)];
        $kept = $this->grant('Ayto.', 2025, 100_000, ['received_cents' => 90_000]);
        $taken = $this->grant('Ayto.', 2024, 100_000, ['received_cents' => 90_000]);

        $this->list()
            ->mountAction(TestAction::make('linkToTreasury')->table($kept))
            ->fillForm(['grant' => 'g-2'])
            ->assertSchemaStateSet(['received_by_hand' => false])
            ->fillForm(['grant' => 'g-1'])
            ->assertSchemaStateSet(['received_by_hand' => true, 'received_cents' => '900,00'])
            ->assertMountedActionModalSee(['Revisa lo cobrado', '900,00'])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertSame([true, 300_000, 90_000], [$kept->refresh()->received_by_hand, $kept->awarded_cents, $kept->received_cents]);

        $this->list()->callAction(TestAction::make('linkToTreasury')->table($taken), data: ['grant' => 'g-2'])->assertHasNoFormErrors();
        $this->assertSame([false, 200_000], [$taken->refresh()->received_by_hand, $taken->received_cents]);
    }

    public function test_what_was_received_is_taken_by_hand_and_given_back_in_the_form(): void
    {
        $grant = $this->followed();
        $edit = Livewire::test(EditGrant::class, ['record' => $grant->getKey()])
            ->fillForm(['received_by_hand' => true])
            ->assertFormFieldEnabled('received_cents')
            ->assertFormFieldDisabled('awarded_cents')
            ->fillForm(['received_cents' => '3000,01'])
            ->call('save')
            ->assertHasFormErrors(['received_cents']);
        $edit->fillForm(['received_cents' => ''])->call('save')->assertHasNoFormErrors();
        $this->assertSame([true, null], [$grant->refresh()->received_by_hand, $grant->received_cents]);

        Livewire::test(EditGrant::class, ['record' => $grant->getKey()])
            ->fillForm(['received_by_hand' => false])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSchemaStateSet(['received_cents' => '2000,00']);
        $this->assertSame([false, 200_000], [$grant->refresh()->received_by_hand, $grant->received_cents]);
    }

    public function test_one_written_by_hand_has_no_box_for_it(): void
    {
        Livewire::test(CreateGrant::class)->assertFormFieldHidden('received_by_hand')->assertFormFieldEnabled('received_cents');
    }

    public function test_the_list_says_how_each_one_stands(): void
    {
        $grant = $this->followed();
        $this->list()->assertSee('Importes de la tesorería')->assertDontSee('Importes a 10/04/2027');

        $this->travelTo('2027-04-12 10:00:00');
        $this->list()->assertSee('Importes a 10/04/2027');

        $grant->forceFill(['source_withdrawn_at' => now()])->save();
        $this->list()->assertSee('No sale en el portal: la tesorería ya no la da por concedida');
    }

    public function test_the_list_warns_while_the_treasury_does_not_answer_and_some_follow_it(): void
    {
        $warning = 'No se pueden leer las subvenciones de la tesorería';
        $this->treasury->failure = new RuntimeException('down');
        $this->list()->assertDontSee($warning);
        $this->treasury->failure = null;
        $this->followed();
        $this->list()->assertDontSee($warning);

        $this->treasury->failure = new RuntimeException('down');
        $this->list()->assertSee($warning);

        $this->withoutReceivedGrants();
        $this->list()->assertSee($warning)->assertActionHidden('addFromTreasury');
    }

    public function test_the_amounts_are_brought_up_to_date_with_a_button(): void
    {
        $this->list()->assertActionHidden('refreshFromTreasury');
        $grant = $this->followed();
        $this->treasury->grants = [$this->received('g-1', received: 1_000)];

        $this->list()->callAction('refreshFromTreasury')->assertNotified('Importes al día');
        $this->assertSame(1_000, $grant->refresh()->received_cents);

        $this->treasury->failure = new RuntimeException('down');
        $this->list()->callAction('refreshFromTreasury')->assertNotified('No se pueden leer las subvenciones de la tesorería');
        $this->assertSame(1_000, $grant->refresh()->received_cents);
    }

    public function test_without_a_treasury_the_page_is_as_before(): void
    {
        $this->withoutReceivedGrants();
        $manual = $this->grant('Ayto.', 2025, 100_000);

        $this->list()->assertActionHidden('addFromTreasury')->assertActionHidden('refreshFromTreasury')->assertDontSee('tesorería');
        $this->assertTrue($this->rowAction('linkToTreasury', $manual));
    }

    public function test_one_the_treasury_withdrew_while_the_dialog_was_open_is_refused_with_its_reason(): void
    {
        $list = $this->list()->mountAction('addFromTreasury')->fillForm(['grant' => 'g-1']);
        app(FollowedGrantsInterface::class)->add('g-1', new GrantTextsDTO('Ayuntamiento', 'Otra persona', 2027));

        $list->callMountedAction()->assertHasFormErrors(['grant']);

        $this->assertSame(1, GrantModel::query()->count());
    }

    public function test_what_was_given_back_is_written_by_hand_too(): void
    {
        Livewire::test(CreateGrant::class)
            ->fillForm(['grantor' => 'A', 'purpose' => 'B', 'year' => 2025, 'awarded_cents' => '100', 'received_cents' => '100', 'returned_cents' => '12,50'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1_250, GrantModel::query()->sole()->returned_cents);
    }

    /**
     * @return Testable<ListGrants>
     */
    private function list(): Testable
    {
        $this->app->forgetScopedInstances();

        return Livewire::test(ListGrants::class);
    }

    private function followed(): GrantModel
    {
        $this->app->forgetScopedInstances();
        app(FollowedGrantsInterface::class)->add('g-1', new GrantTextsDTO('Ayuntamiento', 'Premios', 2027));

        return GrantModel::query()->sole();
    }

    /** Whether the row leaves the action out, asked with the row itself (see the panel's rules) */
    private function rowAction(string $name, GrantModel $grant): bool
    {
        return $this->list()->instance()->getTable()->getAction($name)?->record($grant)->isHidden() ?? false;
    }

    private function received(string $id, ?string $purpose = null, int $received = 200_000): ReceivedGrantDTO
    {
        return new ReceivedGrantDTO($id, 'Ayuntamiento', 'Ayudas a asociaciones 2027', $purpose, '2027-03-15', 300_000, $received, 0);
    }
}
