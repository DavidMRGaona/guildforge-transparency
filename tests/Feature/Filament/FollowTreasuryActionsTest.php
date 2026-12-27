<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Application\Association\Grants\DTOs\ReceivedGrantDTO;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\DTOs\GrantTextsDTO;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\DTOs\ReceivedSeenDTO;
use Modules\Transparency\Application\Services\FollowedGrantsInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\ValueObjects\Euros;
use Modules\Transparency\Filament\Resources\GrantResource;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\CreateGrant;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\EditGrant;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\ListGrants;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyPermissions;
use Modules\Transparency\Tests\Support\CreatesGrants;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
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

    private const string RECEIVES_LESS = 'La tesorería dice ahora que se ha cobrado menos de lo que pone aquí. Cierra esta ventana y vuelve a abrirla.';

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

    /** It is not known whether nothing came in, or nobody said it in the treasury, which is where to say it first */
    public function test_nothing_received_is_told_and_may_be_written_by_hand(): void
    {
        $this->treasury->grants = [$this->received('g-1', 'Premios', received: 0), $this->received('g-2', 'Mesas')];
        $this->list()->mountAction('addFromTreasury')->fillForm(['grant' => 'g-2'])->assertMountedActionModalDontSee('Revisa lo cobrado');

        $list = $this->list()
            ->mountAction('addFromTreasury')
            ->fillForm(['grant' => 'g-1'])
            ->assertMountedActionModalSee(['Revisa lo cobrado', 'en "Cobrado antes"'])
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
            ->assertSchemaStateSet([$this->of('received_by_hand', 'g-2') => false])
            ->fillForm(['grant' => 'g-1'])
            ->assertSchemaStateSet([$this->of('received_by_hand', 'g-1') => true, $this->of('received_cents', 'g-1') => '900,00'])
            ->assertMountedActionModalSee(['Revisa lo cobrado', '900,00'])
            ->assertMountedActionModalSee('en "Cobrado antes"')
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

        $grant->update(['received_by_hand' => true]);
        $this->list()->assertSee('Importes a 10/04/2027, salvo lo cobrado');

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

    public function test_one_somebody_else_added_while_the_dialog_was_open_is_not_there_to_choose(): void
    {
        $list = $this->list()->mountAction('addFromTreasury')->fillForm(['grant' => 'g-1']);
        app(FollowedGrantsInterface::class)->add('g-1', new GrantTextsDTO('Ayuntamiento', 'Otra persona', 2027));

        $list->callMountedAction()->assertHasFormErrors(['grant']);

        $this->assertSame(1, GrantModel::query()->count());
    }

    public function test_one_the_treasury_withdrew_while_the_dialog_was_open_is_not_added(): void
    {
        $list = $this->list()->mountAction('addFromTreasury')->fillForm(['grant' => 'g-1']);
        $this->treasury->grants = [];
        $this->app->forgetScopedInstances();

        $list->callMountedAction()->assertHasFormErrors(['grant']);

        $this->assertSame(0, GrantModel::query()->count());
    }

    public function test_made_public_while_the_dialog_was_open_asks_for_the_box(): void
    {
        $list = $this->list()->mountAction('addFromTreasury')->fillForm(['grant' => 'g-1']);
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(public: [PortalBlock::Grants]));
        $this->app->forgetScopedInstances();

        $list->callMountedAction()->assertHasFormErrors(['public' => 'accepted']);

        $this->assertSame(0, GrantModel::query()->count());
    }

    public function test_linking_does_not_lose_what_somebody_wrote_while_the_dialog_was_open(): void
    {
        $this->treasury->grants = [$this->received('g-1', received: 0)];
        $manual = $this->grant('Ayto.', 2025, 300_000);
        $list = $this->list()->mountAction(TestAction::make('linkToTreasury')->table($manual))->fillForm(['grant' => 'g-1']);
        GrantModel::query()->sole()->update(['received_cents' => 100_000]);

        $list->callMountedAction()->assertNotified('Alguien ha cambiado o borrado esta subvención. Recarga la página.');

        $this->assertSame([100_000, false], [$manual->refresh()->received_cents, $manual->followsTreasury()]);
    }

    public function test_linking_does_not_lose_what_was_received_when_the_treasury_says_less_meanwhile(): void
    {
        $this->treasury->grants = [$this->received('g-1', received: 100_000)];
        $manual = $this->grant('Ayto.', 2025, 300_000, ['received_cents' => 90_000]);
        $list = $this->list()->mountAction(TestAction::make('linkToTreasury')->table($manual))->fillForm(['grant' => 'g-1']);
        $this->treasury->grants = [$this->received('g-1', received: 0)];
        $this->app->forgetScopedInstances();

        $list->callMountedAction()->assertNotified(self::RECEIVES_LESS);

        $this->assertSame([90_000, false], [$manual->refresh()->received_cents, $manual->followsTreasury()]);
    }

    /**
     * The dialog is drawn again when the box is unticked, with what the treasury says by then. A click on
     * the button waits for that answer, so a lower figure may have been saved without anybody seeing it
     */
    #[DataProvider('figuresWhileTheDialogIsOpen')]
    public function test_a_treasury_that_goes_down_while_the_dialog_is_open_is_refused(int $onChoosing, int $onUnticking, int $onSaving, bool $linked): void
    {
        $says = function (int $cents): void {
            $this->treasury->grants = [$this->received('g-1', received: $cents)];
            $this->app->forgetScopedInstances();
        };
        $says($onChoosing);
        $manual = $this->grant('Ayto.', 2025, 300_000, ['received_cents' => 90_000]);
        $list = $this->list()
            ->mountAction(TestAction::make('linkToTreasury')->table($manual))
            ->fillForm(['grant' => 'g-1'])
            ->assertSchemaStateSet([$this->of('received_by_hand', 'g-1') => true]);

        $says($onUnticking);
        $list->fillForm([$this->of('received_by_hand', 'g-1') => false])->assertMountedActionModalSee('Cobrado: '.Euros::ofCents($onUnticking)->toDisplayText('es'));
        $says($onSaving);
        $list->callMountedAction()->assertNotified($linked
            ? 'La subvención ya sigue a la tesorería'
            : self::RECEIVES_LESS);

        $this->assertSame([$linked ? $onSaving : 90_000, $linked], [$manual->refresh()->received_cents, $manual->followsTreasury()]);
    }

    /**
     * @return array<string, array{int, int, int, bool}> what the treasury says on choosing, on unticking and on saving, and whether it is linked
     */
    public static function figuresWhileTheDialogIsOpen(): array
    {
        return [
            'it goes up before saving' => [50_000, 50_000, 60_000, true],
            'it goes down before the dialog is drawn again' => [50_000, 0, 0, false],
            'it goes down and up again, not as far' => [50_000, 40_000, 45_000, false],
            'it goes down and up again' => [50_000, 40_000, 50_000, true],
            'it goes up, is seen, and goes down' => [50_000, 60_000, 55_000, false],
        ];
    }

    /** Refused, it may be linked with the lower figure once the dialog is opened again and shows it */
    public function test_a_lower_figure_is_accepted_when_the_dialog_is_opened_again(): void
    {
        $this->treasury->grants = [$this->received('g-1', received: 50_000)];
        $manual = $this->grant('Ayto.', 2025, 300_000, ['received_cents' => 90_000]);
        $link = TestAction::make('linkToTreasury')->table($manual);
        $list = $this->list()->mountAction($link)->fillForm(['grant' => 'g-1']);
        $list->set($this->box($list), false);
        $this->treasuryNowSays($this->received('g-1', received: 0));
        $list->callMountedAction()->assertNotified(self::RECEIVES_LESS);
        $this->assertSame([90_000, false], [$manual->refresh()->received_cents, $manual->followsTreasury()]);

        $list->unmountAction()->mountAction($link)->fillForm(['grant' => 'g-1'])->assertMountedActionModalSee('Cobrado: 0,00');
        $list->set($this->box($list), false)->callMountedAction()->assertNotified('La subvención ya sigue a la tesorería');

        $this->assertSame([0, true], [$manual->refresh()->received_cents, $manual->followsTreasury()]);
    }

    /**
     * The box on the page is still the one of the grant chosen before: what is done with it says nothing of
     * another whose figure nobody has seen. Livewire sends it all at once, or what was done after choosing
     * once the choice is answered.
     */
    #[TestWith([true])]
    #[TestWith([false])]
    public function test_what_is_done_before_the_one_chosen_is_drawn_loses_nothing(bool $atOnce): void
    {
        $this->treasury->grants = [$this->received('g-1', received: 50_000), $this->received('g-2', received: 0)];
        $manual = $this->grant('Ayto.', 2025, 300_000, ['received_cents' => 90_000]);
        $list = $this->list()->mountAction(TestAction::make('linkToTreasury')->table($manual))->fillForm(['grant' => 'g-1']);
        [$choice, $box] = [['mountedActions.0.data.grant' => 'g-2'], [$this->box($list) => false]];

        if (! $atOnce) {
            $list->update(updates: $choice);
        }
        $list->update(calls: [['method' => 'callMountedAction', 'params' => [], 'path' => '']], updates: $atOnce ? [...$choice, ...$box] : $box);

        $this->assertSame(['g-2', 90_000, true], [$manual->refresh()->source_grant_id, $manual->received_cents, $manual->received_by_hand]);
    }

    /** The page kept no figure as seen: whatever the treasury says is less than nobody saw */
    public function test_what_was_written_is_not_lost_when_no_figure_is_known_to_have_been_seen(): void
    {
        $this->treasury->grants = [$this->received('g-1', received: 50_000)];
        $manual = $this->grant('Ayto.', 2025, 300_000, ['received_cents' => 90_000]);
        $list = $this->list()->mountAction(TestAction::make('linkToTreasury')->table($manual))->fillForm(['grant' => 'g-1']);

        $list->set('mountedActions.0.data.'.$this->of('received_treasury', 'g-1'), null)->set($this->box($list), false);
        $list->callMountedAction()->assertNotified(self::RECEIVES_LESS);

        $this->assertSame([90_000, false], [$manual->refresh()->received_cents, $manual->followsTreasury()]);
    }

    public function test_ids_of_digits_alone_are_told_apart_too(): void
    {
        $this->treasury->grants = [$this->received('5', received: 50_000), $this->received('6', received: 0)];
        $manual = $this->grant('Ayto.', 2025, 300_000, ['received_cents' => 90_000]);
        $list = $this->list()->mountAction(TestAction::make('linkToTreasury')->table($manual))->fillForm(['grant' => '5']);
        $list->set($this->box($list), false)->fillForm(['grant' => '6'])->callMountedAction()->assertNotified('La subvención ya sigue a la tesorería');

        $this->assertSame(['6', 90_000, true], [$manual->refresh()->source_grant_id, $manual->received_cents, $manual->received_by_hand]);
    }

    /** Until the one chosen is on the page there is nothing to decide about it */
    public function test_the_box_and_the_button_wait_for_the_one_chosen(): void
    {
        $manual = $this->grant('Ayto.', 2025, 300_000, ['received_cents' => 90_000]);
        $html = $this->list()->mountAction(TestAction::make('linkToTreasury')->table($manual))->fillForm(['grant' => 'g-1'])->getMountedActionModalHtml();

        foreach (['<input[^>]*type="checkbox"' => 'mountedActions\.0\.data\.grant', '<button[^>]*type="submit"' => 'callMountedAction, mountedActions\.0\.data\.grant'] as $control => $target) {
            $this->assertSame(1, preg_match('/'.$control.'[^>]*>/s', $html, $found));
            $this->assertStringContainsString('wire:loading.attr="disabled"', $found[0]);
            $this->assertMatchesRegularExpression('/wire:target="'.$target.'"/', $found[0]);
        }
    }

    /**
     * Chosen again while the treasury does not say it, there is no box nor figure on the page: what was seen
     * before says nothing of a box nobody unticked. Sent once more after a refusal, it is the same.
     */
    #[DataProvider('whileItIsNotOffered')]
    public function test_choosing_one_again_while_it_is_not_offered_loses_nothing(?string $away, bool $isWithdrawn, bool $isSentTwice): void
    {
        [$one, $other] = [$this->received('g-1', received: 50_000), $this->received('g-2', received: 0)];
        $this->treasury->grants = [$one, $other];
        $manual = $this->grant('Ayto.', 2025, 300_000, ['received_cents' => 90_000]);
        $list = $this->list()->mountAction(TestAction::make('linkToTreasury')->table($manual))->fillForm(['grant' => 'g-1'])->fillForm(['grant' => $away]);

        $this->treasury->failure = $isWithdrawn ? null : new RuntimeException('down');
        $this->treasuryNowSays($other);
        $list->fillForm(['grant' => 'g-1']);
        if ($isSentTwice) {
            $list->callMountedAction()->assertHasFormErrors(['grant']);
        }
        $this->treasury->failure = null;
        $this->treasuryNowSays($one, $other);

        $list->callMountedAction()->assertNotified(self::RECEIVES_LESS);
        $this->assertSame([90_000, false], [$manual->refresh()->received_cents, $manual->followsTreasury()]);
    }

    /**
     * @return iterable<string, array{string|null, bool, bool}> what is chosen in between, whether the treasury withdrew it rather than not
     *                                                          answering, and whether it is sent before it is offered again
     */
    public static function whileItIsNotOffered(): iterable
    {
        foreach (['another one' => 'g-2', 'none' => null] as $between => $away) {
            foreach (['does not answer' => false, 'withdrew it' => true] as $why => $isWithdrawn) {
                yield "$between chosen in between, and the treasury $why" => [$away, $isWithdrawn, false];
                yield "$between chosen in between, and the treasury $why, sent twice" => [$away, $isWithdrawn, true];
            }
        }
    }

    /** Going to another one and back, a figure lower than the one seen first is not taken for seen */
    public function test_choosing_the_same_one_again_does_not_make_a_lower_figure_seen(): void
    {
        $this->treasury->grants = [$this->received('g-1', received: 50_000), $this->received('g-2', received: 100_000)];
        $manual = $this->grant('Ayto.', 2025, 300_000, ['received_cents' => 90_000]);
        $list = $this->list()->mountAction(TestAction::make('linkToTreasury')->table($manual))->fillForm(['grant' => 'g-1']);
        $box = $this->box($list);
        $list->fillForm(['grant' => 'g-2']);
        $this->treasuryNowSays($this->received('g-1', received: 0), $this->received('g-2', received: 100_000));

        $list->fillForm(['grant' => 'g-1'])->set($box, false)->callMountedAction()->assertNotified(self::RECEIVES_LESS);

        $this->assertSame([90_000, false], [$manual->refresh()->received_cents, $manual->followsTreasury()]);
    }

    public function test_one_withdrawn_while_its_dialog_was_open_is_not_shown_again_unawares(): void
    {
        $grant = $this->followed();
        $list = $this->list()->mountAction(TestAction::make('unlinkFromTreasury')->table($grant));
        GrantModel::query()->sole()->forceFill(['source_withdrawn_at' => now()])->save();

        $list->callMountedAction()->assertNotified('Alguien ha cambiado o borrado esta subvención. Recarga la página.');
        $this->assertTrue($grant->refresh()->followsTreasury());

        $this->list()->callAction(TestAction::make('unlinkFromTreasury')->table($grant))->assertNotified('Ahora se lleva a mano');
        $this->assertFalse($grant->refresh()->followsTreasury());
    }

    /** One tab opened before somebody wrote by hand what was received, or linked the grant */
    public function test_an_old_form_does_not_give_what_was_received_back_to_the_treasury(): void
    {
        $this->treasury->grants = [$this->received('g-1', received: 0)];
        $manual = $this->grant('Ayto.', 2025, 300_000, ['received_cents' => 90_000]);
        $beforeLinking = Livewire::test(EditGrant::class, ['record' => $manual->getKey()]);
        app(FollowedGrantsInterface::class)->link($manual->id, 'g-1', new ReceivedSeenDTO(90_000, 0));
        $beforeWriting = Livewire::test(EditGrant::class, ['record' => $manual->getKey()]);
        GrantModel::query()->sole()->update(['received_by_hand' => true, 'received_cents' => 90_000]);

        foreach ([$beforeLinking, $beforeWriting] as $old) {
            $old->fillForm(['purpose' => 'Corregida'])->call('save')->assertNotified('Alguien ha cambiado o borrado esta subvención. Recarga la página.');
            $manual->refresh();
            $this->assertSame([true, 90_000], [$manual->received_by_hand, $manual->received_cents]);
            $this->assertNotSame('Corregida', $manual->purpose);
        }
    }

    public function test_giving_it_back_to_the_treasury_says_what_is_lost(): void
    {
        $grant = $this->followed();
        $grant->update(['received_by_hand' => true, 'received_cents' => 90_000]);
        $warning = 'Al guardar, lo cobrado vuelve a ser lo que diga la tesorería';

        $edit = Livewire::test(EditGrant::class, ['record' => $grant->getKey()])->assertDontSee($warning)
            ->fillForm(['received_by_hand' => false])->assertSee([$warning, '900,00'])
            ->call('save')->assertHasNoFormErrors()->assertDontSee($warning);
        // The same tab goes on saving
        $edit->fillForm(['purpose' => 'Otra vez'])->call('save')->assertHasNoFormErrors();

        $this->assertSame('Otra vez', $grant->refresh()->purpose);
    }

    /** What came of the treasury may not fit the form, and its words are mended all the same */
    public function test_amounts_that_do_not_fit_are_kept_while_nobody_changes_them(): void
    {
        $this->treasury->grants = [$this->received('g-1', received: 350_000)];
        $grant = $this->followed();
        app(FollowedGrantsInterface::class)->unlink($grant->id, withdrawnSeen: false);
        $edit = Livewire::test(EditGrant::class, ['record' => $grant->getKey()]);

        $edit->fillForm(['purpose' => 'Corregida'])->call('save')->assertHasNoFormErrors();
        $edit->fillForm(['received_cents' => '3400,00'])->call('save')->assertHasFormErrors(['received_cents']);

        $this->assertSame(['Corregida', 350_000], [$grant->refresh()->purpose, $grant->received_cents]);
    }

    public function test_more_grants_in_the_list_take_no_more_queries(): void
    {
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->list()->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->grant('Uno', 2025, 1_000);
        $queries();
        $before = $queries();
        $this->grant('Dos', 2025, 1_000);
        $this->grant('Tres', 2025, 1_000);

        $this->assertSame($before, $queries());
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
     * The box that says whether what was received is written here, as the page has it now
     *
     * @param  Testable<ListGrants>  $list
     */
    private function box(Testable $list): string
    {
        $this->assertSame(1, preg_match('/mountedActions\.0\.data\.received_by_hand\w*/', $list->getMountedActionModalHtml(), $found));

        return $found[0];
    }

    /** The name of a field of the dialog that is of one grant alone */
    private function of(string $field, string $grant): string
    {
        return $field.'_'.hash('xxh128', $grant);
    }

    private function treasuryNowSays(ReceivedGrantDTO ...$grants): void
    {
        $this->treasury->grants = array_values($grants);
        $this->app->forgetScopedInstances();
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
