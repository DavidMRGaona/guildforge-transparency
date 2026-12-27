<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Application\Services\UserServiceInterface;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Filament\Support\PanelNavigationGroup;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Filament\Resources\BoardMemberResource;
use Modules\Transparency\Filament\Resources\BoardMemberResource\Pages\CreateBoardMember;
use Modules\Transparency\Filament\Resources\BoardMemberResource\Pages\EditBoardMember;
use Modules\Transparency\Filament\Resources\BoardMemberResource\Pages\ListBoardMembers;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyPermissions;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Filament\AssertsGlobalSearchConvention;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;

/**
 * «Asociación → Transparencia → Junta directiva»: the board's whole history, written with
 * `transparency.manage` and nothing else.
 */
final class BoardMemberResourceTest extends ModuleTestCase
{
    use ActsWithTransparencyPermissions;
    use AssertsGlobalSearchConvention;
    use CreatesBoardMembers;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([BoardMemberResource::class]);
        $this->actingAs($this->userWith(TransparencyPermissions::MANAGE));
    }

    public function test_it_is_a_child_of_the_transparency_entry_in_the_association_group(): void
    {
        $this->assertSame(PanelNavigationGroup::Association->getLabel(), BoardMemberResource::getNavigationGroup());
        $this->assertSame('Transparencia', BoardMemberResource::getNavigationParentItem());
        // The parent is the documents entry: same label and same group, or the child would not show
        $this->assertSame(TransparencyDocumentResource::getNavigationLabel(), BoardMemberResource::getNavigationParentItem());
        $this->assertSame(TransparencyDocumentResource::getNavigationGroup(), BoardMemberResource::getNavigationGroup());
        $this->assertSame(30, TransparencyDocumentResource::getNavigationSort());
        $this->assertSame('Junta directiva', BoardMemberResource::getNavigationLabel());
        $this->assertSame('cargo de la junta', BoardMemberResource::getModelLabel());
        $this->assertSame('cargos de la junta', BoardMemberResource::getPluralModelLabel());
        $this->assertSame('junta-directiva', BoardMemberResource::getSlug());
        $this->assertSame(20, BoardMemberResource::getNavigationSort());
    }

    public function test_without_the_permission_nothing_is_reachable(): void
    {
        $entry = $this->boardMember('Presidencia', 'Luis Pérez');
        $this->actingAs($this->userWith());

        $this->assertFalse(BoardMemberResource::canViewAny());
        $this->assertFalse(BoardMemberResource::canCreate());
        $this->assertFalse(BoardMemberResource::canEdit($entry));
        $this->assertFalse(BoardMemberResource::canDelete($entry));
        Livewire::test(ListBoardMembers::class)->assertForbidden();
        Livewire::test(CreateBoardMember::class)->assertForbidden();
        Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()])->assertForbidden();
    }

    public function test_managing_the_portal_gives_every_ability(): void
    {
        $entry = $this->boardMember('Presidencia', 'Luis Pérez');

        $this->assertTrue(BoardMemberResource::canViewAny());
        $this->assertTrue(BoardMemberResource::canCreate());
        $this->assertTrue(BoardMemberResource::canEdit($entry));
        $this->assertTrue(BoardMemberResource::canDelete($entry));
        $this->assertFalse(BoardMemberResource::canDeleteAny(), 'Deleted one at a time, with its confirmation');
    }

    public function test_the_list_keeps_the_whole_history_and_filters_current_and_past(): void
    {
        $this->travelTo('2026-06-15 12:00:00');
        $current = $this->boardMember('Presidencia', 'Luis Pérez', ['starts_on' => '2024-01-01']);
        $endsToday = $this->boardMember('Tesorería', 'Marta Ruiz', ['starts_on' => '2024-01-01', 'ends_on' => '2026-06-15']);
        $past = $this->boardMember('Secretaría', 'Eva Gil', ['starts_on' => '2018-01-01', 'ends_on' => '2022-01-01']);

        Livewire::test(ListBoardMembers::class)
            ->assertCanSeeTableRecords([$current, $endsToday, $past])
            ->filterTable('state', 'current')
            ->assertCanSeeTableRecords([$current, $endsToday])
            ->assertCanNotSeeTableRecords([$past])
            ->filterTable('state', 'past')
            ->assertCanSeeTableRecords([$past])
            ->assertCanNotSeeTableRecords([$current, $endsToday]);
    }

    public function test_the_list_searches_by_position_and_by_name(): void
    {
        $president = $this->boardMember('Presidencia', 'Luis Pérez');
        $treasurer = $this->boardMember('Tesorería', 'Marta Ruiz');

        Livewire::test(ListBoardMembers::class)
            ->searchTable('Tesor')
            ->assertCanSeeTableRecords([$treasurer])
            ->assertCanNotSeeTableRecords([$president])
            ->searchTable('Luis')
            ->assertCanSeeTableRecords([$president])
            ->assertCanNotSeeTableRecords([$treasurer]);
    }

    public function test_the_global_search_looks_at_position_and_name_only(): void
    {
        $this->assertSame(['position', 'display_name'], BoardMemberResource::getGloballySearchableAttributes());
    }

    public function test_the_resource_declares_what_the_panel_search_looks_at(): void
    {
        $this->assertPanelResourcesDeclareGlobalSearch('Modules\\Transparency\\');
    }

    public function test_it_creates_an_entry(): void
    {
        $account = $this->account('Ana Pública');

        Livewire::test(CreateBoardMember::class)
            ->fillForm([
                'position' => '  Presidencia ',
                'display_name' => 'Ana Escrita',
                'user_id' => $account->id,
                'starts_on' => '2025-03-01',
                'ends_on' => null,
                'sort' => 2,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $entry = BoardMemberModel::query()->sole();
        $this->assertSame('Presidencia', $entry->position);
        $this->assertSame('Ana Escrita', $entry->display_name);
        $this->assertSame($account->id, $entry->user_id);
        $this->assertSame('2025-03-01', $entry->starts_on->toDateString());
        $this->assertNull($entry->ends_on);
        $this->assertSame(2, $entry->sort);
    }

    public function test_it_edits_and_deletes_an_entry_with_confirmation_in_the_dialog(): void
    {
        $entry = $this->boardMember('Presidencia', 'Luis Pérez');

        Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()])
            ->fillForm(['display_name' => 'Luis Pérez Gómez', 'ends_on' => '2026-01-31'])
            ->call('save')
            ->assertHasNoFormErrors();

        $entry->refresh();
        $this->assertSame('Luis Pérez Gómez', $entry->display_name);
        $this->assertSame('2026-01-31', $entry->ends_on?->toDateString());

        Livewire::test(ListBoardMembers::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($entry), data: ['confirmation' => false])
            ->assertHasFormErrors(['confirmation' => 'accepted']);
        $this->assertModelExists($entry);

        Livewire::test(ListBoardMembers::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($entry), data: ['confirmation' => true])
            ->assertNotified();
        $this->assertModelMissing($entry);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'position missing' => [['position' => ''], 'position'],
            'position too long' => [['position' => str_repeat('a', 81)], 'position'],
            'name missing' => [['display_name' => ''], 'display_name'],
            'name too long' => [['display_name' => str_repeat('a', 121)], 'display_name'],
            'start missing' => [['starts_on' => null], 'starts_on'],
            'end before start' => [['starts_on' => '2025-03-01', 'ends_on' => '2025-02-28'], 'ends_on'],
            'negative order' => [['sort' => -1], 'sort'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidInput')]
    public function test_it_refuses_invalid_input(array $override, string $field): void
    {
        Livewire::test(CreateBoardMember::class)
            ->fillForm(array_merge([
                'position' => 'Presidencia',
                'display_name' => 'Ana Escrita',
                'starts_on' => '2025-03-01',
                'sort' => 0,
            ], $override))
            ->call('create')
            ->assertHasFormErrors([$field]);

        $this->assertSame(0, BoardMemberModel::query()->count());
    }

    public function test_it_accepts_an_entry_that_ends_the_day_it_starts(): void
    {
        Livewire::test(CreateBoardMember::class)
            ->fillForm(['position' => 'Vocalía', 'display_name' => 'Ana', 'starts_on' => '2025-03-01', 'ends_on' => '2025-03-01', 'sort' => 0])
            ->call('create')
            ->assertHasNoFormErrors();
    }

    public function test_it_refuses_a_forged_account_that_the_selector_would_not_offer(): void
    {
        $bot = $this->bot();

        Livewire::test(CreateBoardMember::class)
            ->fillForm(['position' => 'Presidencia', 'display_name' => 'Ana', 'user_id' => $bot->id, 'starts_on' => '2025-03-01', 'sort' => 0])
            ->call('create')
            ->assertHasFormErrors(['user_id']);

        $this->assertSame(0, BoardMemberModel::query()->count());
    }

    public function test_an_entry_whose_linked_account_is_no_longer_offered_can_still_be_edited(): void
    {
        $account = $this->account('Ana Pública');
        $entry = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $account->delete();

        Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()])
            ->fillForm(['position' => 'Vicepresidencia'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($account->id, $entry->refresh()->user_id);
    }

    public function test_an_erased_name_is_told_in_the_list_and_cannot_be_written_again(): void
    {
        $entry = $this->boardMember('Presidencia', 'Luis Pérez', ['ends_on' => '2024-06-30']);
        $page = Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()])->assertFormFieldEnabled('display_name');
        // Erased while the form was open with the name in it
        BoardMemberModel::query()->whereKey($entry->id)->update(['display_name' => null]);

        $page->fillForm(['position' => 'Presidencia interina'])->call('save')->assertHasNoFormErrors();

        $this->assertNull($entry->refresh()->display_name);
        $this->assertSame('Presidencia interina', $entry->position);

        Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()])
            ->assertFormFieldDisabled('display_name')
            ->fillForm(['display_name' => 'Luis Pérez', 'sort' => 3])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertNull($entry->refresh()->display_name);
        $this->assertSame(3, $entry->sort);

        Livewire::test(ListBoardMembers::class)->assertSee('Nombre borrado');
    }

    /**
     * The name is left as it is: a disabled field is not saved, but it is still validated
     */
    public function test_a_position_whose_name_was_erased_can_still_be_saved(): void
    {
        $entry = $this->boardMember('Presidencia', 'Luis Pérez', ['ends_on' => '2024-06-30']);
        BoardMemberModel::query()->whereKey($entry->id)->update(['display_name' => null]);

        Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()])
            ->fillForm(['sort' => 7])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(7, $entry->refresh()->sort);
        $this->assertNull($entry->display_name);
    }

    public function test_no_account_can_be_linked_to_an_erased_name_even_by_force(): void
    {
        $entry = $this->boardMember('Presidencia', 'Luis Pérez', ['ends_on' => '2024-06-30']);
        BoardMemberModel::query()->whereKey($entry->id)->update(['display_name' => null]);

        Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()])
            ->assertFormFieldDisabled('user_id')
            ->set('data.user_id', $this->account('Luis Pérez')->id)
            ->call('save');

        $this->assertNull($entry->refresh()->user_id);
    }

    public function test_a_name_waiting_to_be_erased_says_when_it_goes_and_what_decides_it(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 12:00:00', 'Europe/Madrid'));
        $entry = $this->pendingName(['ends_on' => '2026-01-31']);

        Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()])
            ->assertSee('Este nombre se borrará el 31/01/2032.')
            ->assertSee('Esta fecha decide cuándo se borra el nombre. Puedes corregirla hasta entonces. Una vez borrado, el nombre no se puede recuperar.')
            // Follows the date being written, before saving it
            ->fillForm(['ends_on' => null])
            ->assertSee('Este nombre está pendiente de borrarse: el plazo cuenta desde la fecha de fin, que falta.')
            // Linked to an account it follows that account
            ->fillForm(['user_id' => $this->account('Luis Pérez')->id])
            ->assertDontSee('pendiente de borrarse');

        Livewire::test(ListBoardMembers::class)->assertSee('Pendiente de borrarse');
    }

    public function test_other_names_say_nothing_about_being_erased(): void
    {
        $entry = $this->boardMember('Presidencia', 'Luis Pérez', ['ends_on' => '1995-01-01', 'starts_on' => '1990-01-01']);

        Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()])
            ->assertDontSee('no se puede recuperar')
            ->assertFormFieldHidden('name_is_somebody_elses')
            ->assertFormFieldHidden('erase_name_now')
            ->fillForm(['sort' => 2])
            ->call('save')
            ->assertHasNoFormErrors();
        Livewire::test(ListBoardMembers::class)->assertDontSee('Pendiente de borrarse');
    }

    public function test_an_unreadable_period_never_gives_a_date(): void
    {
        $entry = $this->pendingName(['ends_on' => '2010-01-31', 'starts_on' => '2009-01-01']);
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::failing());

        Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()])
            ->assertSee('Este nombre se borrará cuando se cumpla el plazo de "Conservación de exsocios".')
            ->fillForm(['sort' => 2])
            ->call('save')
            ->assertHasNoFormErrors();
    }

    public function test_a_period_switched_off_never_says_that_the_name_will_be_erased(): void
    {
        $entry = $this->pendingName(['ends_on' => '2010-01-31', 'starts_on' => '2009-01-01']);
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::FormerMembers));
        $kept = 'Este nombre se conserva sin fecha de fin mientras el plazo "Conservación de exsocios" esté desactivado en la página Privacidad.';

        Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()])
            ->assertSee($kept.' Si se vuelve a activar, se borrará cuando se cumpla el plazo, contado desde la fecha de fin del cargo. Si ya se ha cumplido, en la siguiente pasada diaria.')
            ->assertFormFieldHidden('erase_name_now')
            // With no end date the period would not even start, so nothing is promised
            ->fillForm(['ends_on' => null])
            ->assertSee($kept.' Si se vuelve a activar, el plazo contará desde la fecha de fin, que falta.')
            ->assertDontSee('se borrará cuando')
            ->assertDontSee('Esta fecha decide cuándo se borra el nombre.')
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(ListBoardMembers::class)->assertSee('Se conserva sin fecha de fin')->assertDontSee('Pendiente de borrarse');
    }

    public function test_the_list_reads_the_period_once_however_many_names_wait(): void
    {
        $this->pendingName();
        $this->pendingName();
        $this->pendingName();
        $policy = $this->createMock(RetentionPolicyInterface::class);
        $policy->expects($this->once())->method('period')->willReturn(null);
        $this->app->instance(RetentionPolicyInterface::class, $policy);

        Livewire::test(ListBoardMembers::class)->assertSeeInOrder(array_fill(0, 3, 'Se conserva sin fecha de fin'));
    }

    /**
     * The sweep of 15 June has already run: the next one is on the 16th at 03:00
     */
    public function test_a_date_that_erases_the_name_in_the_next_sweep_has_to_be_accepted(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 12:00:00', 'Europe/Madrid'));
        $entry = $this->pendingName(['starts_on' => '2018-01-01']);
        $page = Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()])->assertFormFieldHidden('erase_name_now');

        $page->fillForm(['ends_on' => '2020-06-17'])
            ->assertFormFieldHidden('erase_name_now')
            ->assertSee('Este nombre se borrará el 17/06/2026.');

        $page->fillForm(['ends_on' => '2020-06-16'])
            ->assertFormFieldVisible('erase_name_now')
            ->assertSee('Con esta fecha de fin, el nombre se borrará en la próxima pasada diaria.')
            ->assertSee('Este nombre se borrará en la próxima pasada diaria.')
            ->assertDontSee('Este nombre se borrará el')
            ->call('save')
            ->assertHasFormErrors(['erase_name_now']);
        $this->assertNull($entry->refresh()->ends_on);

        $page->fillForm(['erase_name_now' => true])->call('save')->assertHasNoFormErrors();
        $saved = BoardMemberModel::query()->findOrFail($entry->id);
        $this->assertSame('2020-06-16', $saved->ends_on?->format('Y-m-d'));
        $this->assertTrue($saved->name_erasure_pending);
    }

    /**
     * The help and the box to accept always agree, also on the last day: before the sweep of the
     * day the period ends it is already the next one, and the day before it is not
     */
    #[DataProvider('momentsAroundTheEndOfThePeriod')]
    public function test_the_help_and_the_box_tell_the_same_around_the_day_the_period_ends(string $now, bool $nextSweep): void
    {
        $this->travelTo(Carbon::parse($now, 'Europe/Madrid'));
        $entry = $this->pendingName(['starts_on' => '2018-01-01', 'ends_on' => '2020-06-16']);

        $page = Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()]);

        if ($nextSweep) {
            $page->assertSee('Este nombre se borrará en la próxima pasada diaria.')->assertDontSee('Este nombre se borrará el')->assertFormFieldVisible('erase_name_now');
        } else {
            $page->assertSee('Este nombre se borrará el 16/06/2026.')->assertDontSee('en la próxima pasada diaria')->assertFormFieldHidden('erase_name_now');
        }
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function momentsAroundTheEndOfThePeriod(): iterable
    {
        yield 'the day before, with that day\'s sweep still to run' => ['2026-06-15 02:59:00', false];
        yield 'the day before, once swept' => ['2026-06-15 03:00:00', true];
        yield 'the day itself, before the sweep' => ['2026-06-16 02:59:00', true];
        yield 'long after, if no sweep ran' => ['2026-09-01 12:00:00', true];
    }

    public function test_an_erased_name_says_so_instead_of_how_long_it_is_kept(): void
    {
        $entry = $this->boardMember('Presidencia', 'Luis Pérez', ['ends_on' => '2010-06-30', 'starts_on' => '2009-01-01']);
        BoardMemberModel::query()->whereKey($entry->id)->update(['display_name' => null]);

        Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()])
            ->assertSee('El nombre se borró al cumplirse el plazo y no se puede volver a escribir.')
            ->assertSee('No se puede vincular una cuenta a un cargo con el nombre borrado.')
            ->assertDontSee('se conserva mientras siga en el cargo')
            ->assertDontSee('Se busca por nombre público');
    }

    public function test_the_help_of_the_name_says_who_reads_it_now(): void
    {
        $members = 'El nombre que ven los socios.';
        $anybody = 'La junta es pública: este nombre lo ve cualquiera, también fuera de la asociación.';
        Livewire::test(CreateBoardMember::class)->assertSee($members)->assertDontSee($anybody);

        $settings = app(PortalSettingsInterface::class);
        $settings->save(new PortalSettingsDTO(public: [PortalBlock::Board]));
        Livewire::test(CreateBoardMember::class)->assertSee($anybody)->assertDontSee($members);

        $settings->save(new PortalSettingsDTO);
        Livewire::test(CreateBoardMember::class)->assertSee($members)->assertDontSee($anybody);
    }

    /**
     * The setting is named as the page «Privacidad» shows it, in each language
     */
    public function test_the_help_names_the_setting_as_the_privacy_page_does(): void
    {
        foreach (['es', 'en'] as $locale) {
            $setting = (string) __('filament.privacy_settings.periods.former_members.label', [], $locale);
            $this->assertStringNotContainsString('filament.', $setting);

            $this->assertStringContainsString($setting, (string) __('transparency::messages.board.helpers.display_name', [], $locale));
            $this->assertStringContainsString($setting, (string) __('transparency::messages.board.helpers.display_name_public', [], $locale));
            $this->assertStringContainsString($setting, (string) __('transparency::personal_data.board.pending.unknown', [], $locale));
        }
    }

    public function test_only_a_name_said_to_be_somebody_elses_stops_waiting_to_be_erased(): void
    {
        $entry = $this->pendingName();
        $page = Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()]);

        // A typo put right is still the same person
        $page->fillForm(['display_name' => 'Luis Pérez Gil'])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($entry->refresh()->name_erasure_pending);

        // The box alone, with the same name, takes nothing back
        $page->fillForm(['name_is_somebody_elses' => true, 'display_name' => ' Luis Pérez Gil '])->call('save')->assertHasFormErrors(['name_is_somebody_elses']);
        $this->assertTrue($entry->refresh()->name_erasure_pending);

        // Somebody else's name does not expire, whatever the date: nothing to accept
        $page->fillForm(['display_name' => 'Marta Ruiz', 'starts_on' => '2009-01-01', 'ends_on' => '2010-01-01'])
            ->assertFormFieldHidden('erase_name_now')
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertFalse($entry->refresh()->name_erasure_pending);
        $this->assertSame('Marta Ruiz', $entry->display_name);
    }

    public function test_the_mark_cannot_be_taken_off_by_forging_the_box_on_another_entry(): void
    {
        $entry = $this->boardMember('Presidencia', 'Luis Pérez');

        Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()])
            ->set('data.name_is_somebody_elses', true)
            ->set('data.name_erasure_pending', true)
            ->fillForm(['display_name' => 'Marta Ruiz'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($entry->refresh()->name_erasure_pending);
        $this->assertSame('Marta Ruiz', $entry->display_name);
    }

    /**
     * 00:30 in Madrid in summer is 22:30 UTC of the day before: the three states follow the
     * display zone's day, and no entry falls in two of them.
     */
    public function test_the_state_filter_follows_the_display_day_with_its_three_options(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 00:30:00', 'Europe/Madrid'));
        $startsToday = $this->boardMember('Empieza hoy', 'A', ['starts_on' => '2026-06-15']);
        $endsToday = $this->boardMember('Acaba hoy', 'B', ['starts_on' => '2020-01-01', 'ends_on' => '2026-06-15']);
        $endedYesterday = $this->boardMember('Acabó ayer', 'C', ['starts_on' => '2020-01-01', 'ends_on' => '2026-06-14']);
        $noEnd = $this->boardMember('Sin fin', 'D', ['starts_on' => '2020-01-01']);
        $startsTomorrow = $this->boardMember('Empieza mañana', 'E', ['starts_on' => '2026-06-16']);

        Livewire::test(ListBoardMembers::class)
            ->filterTable('state', 'current')
            ->assertCanSeeTableRecords([$startsToday, $endsToday, $noEnd])
            ->assertCanNotSeeTableRecords([$endedYesterday, $startsTomorrow])
            ->filterTable('state', 'past')
            ->assertCanSeeTableRecords([$endedYesterday])
            ->assertCanNotSeeTableRecords([$startsToday, $endsToday, $noEnd, $startsTomorrow])
            ->filterTable('state', 'upcoming')
            ->assertCanSeeTableRecords([$startsTomorrow])
            ->assertCanNotSeeTableRecords([$startsToday, $endsToday, $endedYesterday, $noEnd]);
    }

    public function test_within_the_same_order_the_latest_start_comes_first(): void
    {
        $older = $this->boardMember('Vocalía', 'Antigua', ['sort' => 1, 'starts_on' => '2019-01-01']);
        $newer = $this->boardMember('Vocalía', 'Reciente', ['sort' => 1, 'starts_on' => '2024-01-01']);
        $first = $this->boardMember('Presidencia', 'Primera', ['sort' => 0, 'starts_on' => '2010-01-01']);

        Livewire::test(ListBoardMembers::class)
            ->assertCanSeeTableRecords([$first, $newer, $older], inOrder: true);
    }

    public function test_the_end_column_says_there_is_no_end_date_rather_than_in_force(): void
    {
        $page = Livewire::test(ListBoardMembers::class)->instance();
        $this->assertInstanceOf(ListBoardMembers::class, $page);
        $column = $page->getTable()->getColumn('ends_on');

        $this->assertInstanceOf(TextColumn::class, $column);
        $this->assertSame('Sin fecha de fin', $column->getPlaceholder());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unacceptableTexts(): array
    {
        return [
            'only spaces' => ['    '],
            'a control character' => ["Ana\x07 Pérez"],
            'a line break' => ["Ana\nPérez"],
            'a bidi override' => ["Ana \u{202E}Pérez"],
            'a zero width space' => ["Ana\u{200B}Pérez"],
        ];
    }

    #[DataProvider('unacceptableTexts')]
    public function test_the_texts_refuse_blank_control_and_bidi_characters(string $text): void
    {
        foreach (['position', 'display_name'] as $field) {
            $valid = ['position' => 'Presidencia', 'display_name' => 'Ana Escrita', 'starts_on' => '2025-03-01', 'sort' => 0];
            $valid[$field] = $text;

            Livewire::test(CreateBoardMember::class)
                ->fillForm($valid)
                ->call('create')
                ->assertHasFormErrors([$field]);
        }

        $this->assertSame(0, BoardMemberModel::query()->count());
    }

    public function test_the_texts_accept_accents_and_ordinary_punctuation(): void
    {
        Livewire::test(CreateBoardMember::class)
            ->fillForm(['position' => 'Vocalía 2.ª (juventud)', 'display_name' => "María José O'Brien-Ñúñez", 'starts_on' => '2025-03-01', 'sort' => 0])
            ->call('create')
            ->assertHasNoFormErrors();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function forgedAccounts(): array
    {
        return [
            'an anonymized account' => ['anonymized'],
            'a deactivated account' => ['deactivated'],
            'an account without a public name' => ['unnamed'],
            'a uuid nobody holds' => ['00000000-0000-4000-8000-000000000000'],
            'a value that is not a uuid' => ['not-a-uuid'],
        ];
    }

    #[DataProvider('forgedAccounts')]
    public function test_it_refuses_forged_accounts_the_selector_would_not_offer(string $kind): void
    {
        $value = match ($kind) {
            'anonymized' => $this->anonymizedAccount()->id,
            'deactivated' => $this->deactivatedAccount()->id,
            'unnamed' => UserModel::factory()->create(['display_name' => null])->id,
            default => $kind,
        };

        Livewire::test(CreateBoardMember::class)
            ->fillForm(['position' => 'Presidencia', 'display_name' => 'Ana', 'user_id' => $value, 'starts_on' => '2025-03-01', 'sort' => 0])
            ->call('create')
            ->assertHasFormErrors(['user_id']);

        $this->assertSame(0, BoardMemberModel::query()->count());
    }

    public function test_the_account_is_stored_in_lower_case_and_an_unchanged_one_in_capitals_still_saves(): void
    {
        $account = $this->account('Ana Pública');

        Livewire::test(CreateBoardMember::class)
            ->fillForm(['position' => 'Presidencia', 'display_name' => 'Ana', 'user_id' => strtoupper($account->id), 'starts_on' => '2025-03-01', 'sort' => 0])
            ->call('create')
            ->assertHasNoFormErrors();

        $entry = BoardMemberModel::query()->sole();
        $this->assertSame($account->id, $entry->user_id);

        // The entry's account is deactivated later: saving it again, even written in capitals, is not refused
        $account->delete();
        Livewire::test(EditBoardMember::class, ['record' => $entry->getKey()])
            ->fillForm(['user_id' => strtoupper($account->id), 'position' => 'Vicepresidencia'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame($account->id, $entry->refresh()->user_id);
    }

    private function account(string $displayName): UserModel
    {
        return UserModel::factory()->create(['display_name' => $displayName]);
    }

    private function anonymizedAccount(): UserModel
    {
        $account = $this->account('Persona Anónima');
        app(UserServiceInterface::class)->anonymize($account->id);

        return $account;
    }

    /**
     * A name kept after its account was erased
     *
     * @param  array<string, mixed>  $attributes
     */
    private function pendingName(array $attributes = []): BoardMemberModel
    {
        $entry = $this->boardMember('Presidencia', 'Luis Pérez', $attributes);
        $entry->forceFill(['name_erasure_pending' => true])->save();

        return $entry;
    }

    private function deactivatedAccount(): UserModel
    {
        $account = $this->account('Persona Baja');
        $account->delete();

        return $account;
    }

    private function bot(): UserModel
    {
        $bot = UserModel::factory()->create(['display_name' => 'Bot de prueba']);
        UserModel::query()->withBots()->whereKey($bot->id)->update(['bot_key' => 'transparency.test']);

        return $bot;
    }
}
