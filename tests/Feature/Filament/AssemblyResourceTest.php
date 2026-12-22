<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Filament\Support\PanelNavigationGroup;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Domain\AssemblyRules;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Filament\Resources\AssemblyResource;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\CreateAssembly;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\EditAssembly;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\ListAssemblies;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyPermissions;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\Tests\Support\StoresDatesInAZone;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Filament\AssertsGlobalSearchConvention;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Asociación → Transparencia → Asambleas»: the association's general assemblies, written with
 * `transparency.manage` and nothing else. The date is typed and shown in the display zone and kept
 * as an instant in the storage one; cancelling and deleting ask for a ticked box.
 */
final class AssemblyResourceTest extends ModuleTestCase
{
    use ActsWithTransparencyPermissions;
    use AssertsGlobalSearchConvention;
    use CreatesAssemblies;
    use CreatesTransparencyDocuments;
    use InteractsWithModulePanel;
    use StoresDatesInAZone;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private ?Closure $undoRepeaterFake = null;

    protected function setUp(): void
    {
        parent::setUp();

        // The agenda's items keyed 0, 1, 2… instead of random ids, so errors can be named
        $this->undoRepeaterFake = Repeater::fake();
        $this->registerOnAdminPanel([AssemblyResource::class, TransparencyDocumentResource::class]);
        $this->actingAs($this->userWith(TransparencyPermissions::MANAGE));
    }

    protected function tearDown(): void
    {
        if ($this->undoRepeaterFake instanceof Closure) {
            ($this->undoRepeaterFake)();
        }

        parent::tearDown();
    }

    public function test_it_is_a_child_of_the_transparency_entry_in_the_association_group(): void
    {
        $this->assertSame(PanelNavigationGroup::Association->getLabel(), AssemblyResource::getNavigationGroup());
        $this->assertSame(TransparencyDocumentResource::getNavigationLabel(), AssemblyResource::getNavigationParentItem());
        $this->assertSame('Asambleas', AssemblyResource::getNavigationLabel());
        $this->assertSame('asamblea', AssemblyResource::getModelLabel());
        $this->assertSame('asambleas', AssemblyResource::getPluralModelLabel());
        $this->assertSame('asambleas', AssemblyResource::getSlug());
        $this->assertSame(30, AssemblyResource::getNavigationSort());
    }

    public function test_without_the_permission_nothing_is_reachable(): void
    {
        $assembly = $this->assembly();
        $this->actingAs($this->userWith());

        $this->assertFalse(AssemblyResource::canViewAny());
        $this->assertFalse(AssemblyResource::canCreate());
        $this->assertFalse(AssemblyResource::canEdit($assembly));
        $this->assertFalse(AssemblyResource::canDelete($assembly));
        Livewire::test(ListAssemblies::class)->assertForbidden();
        Livewire::test(CreateAssembly::class)->assertForbidden();
        Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])->assertForbidden();
    }

    public function test_managing_the_portal_gives_every_ability_but_bulk_deletion(): void
    {
        $assembly = $this->assembly();

        $this->assertTrue(AssemblyResource::canViewAny());
        $this->assertTrue(AssemblyResource::canCreate());
        $this->assertTrue(AssemblyResource::canEdit($assembly));
        $this->assertTrue(AssemblyResource::canDelete($assembly));
        $this->assertFalse(AssemblyResource::canDeleteAny(), 'Deleted one at a time, with its confirmation');
    }

    /**
     * The picker shows and takes the date in the display zone; the instant is kept in the storage
     * zone (UTC in tests).
     */
    public function test_it_creates_an_assembly_with_the_date_picker_in_the_display_zone(): void
    {
        $notice = $this->document(['type' => DocumentType::Notices->value, 'title' => 'Convocatoria de marzo']);

        $page = Livewire::test(CreateAssembly::class);
        $this->assertSame('Europe/Madrid', $this->picker($page->instance())->getTimezone());

        $page
            ->fillForm([
                'kind' => AssemblyKind::Extraordinary->value,
                // 19:00 in Madrid in March (UTC+1)
                'held_at' => '2027-03-01 19:00:00',
                'place' => '  Local social, sala grande ',
                'online_url' => ' https://meet.example.org/asamblea ',
                'agenda' => $this->agenda(['  Lectura del acta anterior ', 'Elección de la junta']),
                'notice_document_id' => $notice->id,
                'status' => AssemblyStatus::Called->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $assembly = AssemblyModel::query()->sole();
        $this->assertSame(AssemblyKind::Extraordinary, $assembly->kind);
        $this->assertSame('2027-03-01 18:00:00', $assembly->held_at->setTimezone('UTC')->format('Y-m-d H:i:s'));
        $this->assertSame('2027-03-01 19:00', app(TimezoneServiceInterface::class)->format($assembly->held_at, 'Y-m-d H:i'));
        $this->assertSame('Local social, sala grande', $assembly->place);
        $this->assertSame('https://meet.example.org/asamblea', $assembly->online_url);
        $this->assertSame(['Lectura del acta anterior', 'Elección de la junta'], $assembly->agenda);
        $this->assertSame($notice->id, $assembly->notice_document_id);
        $this->assertSame(AssemblyStatus::Called, $assembly->status);
    }

    public function test_the_form_loads_the_stored_instant_and_the_agenda_in_order(): void
    {
        $assembly = $this->assembly(['held_at' => '2027-07-01 16:30:00', 'agenda' => ['Primero', 'Segundo']]);

        // 18:30 in Madrid in summer (UTC+2): the form shows it so and saves it back unchanged
        $page = Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])
            ->assertSet('data.held_at', '2027-07-01 18:30:00')
            ->assertSchemaStateSet(['held_at' => '2027-07-01 16:30']);

        $this->assertSame('Europe/Madrid', $this->picker($page->instance())->getTimezone());
        $this->assertSame(['Primero', 'Segundo'], array_column(array_values((array) $page->get('data.agenda')), 'item'));
    }

    public function test_an_online_assembly_needs_no_place(): void
    {
        Livewire::test(CreateAssembly::class)
            ->fillForm($this->valid(['place' => null, 'online_url' => 'https://meet.example.org/a']))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertNull(AssemblyModel::query()->sole()->place);
    }

    public function test_it_needs_a_place_or_a_link(): void
    {
        Livewire::test(CreateAssembly::class)
            ->fillForm($this->valid(['place' => '   ', 'online_url' => null]))
            ->call('create')
            ->assertHasFormErrors(['place', 'online_url']);

        $this->assertSame(0, AssemblyModel::query()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'kind missing' => [['kind' => null], 'kind'],
            'kind unknown' => [['kind' => 'annual'], 'kind'],
            'date missing' => [['held_at' => null], 'held_at'],
            'date missing with a second call' => [['held_at' => null, 'second_call_at' => '2027-03-01 19:30:00'], 'held_at'],
            'place too long' => [['place' => str_repeat('a', AssemblyRules::PLACE_MAX_LENGTH + 1)], 'place'],
            'place with a control character' => [['place' => "Local\x07 social"], 'place'],
            'place with a bidi override' => [['place' => "Local \u{202E}social"], 'place'],
            'link over plain http' => [['online_url' => 'http://meet.example.org/a'], 'online_url'],
            'link to a path' => [['online_url' => '/transparencia'], 'online_url'],
            'link with javascript' => [['online_url' => 'javascript:alert(1)'], 'online_url'],
            'link with a user name' => [['online_url' => 'https://ana@meet.example.org/a'], 'online_url'],
            'agenda empty' => [['agenda' => []], 'agenda'],
            'agenda item blank' => [['agenda' => [['item' => 'Lectura del acta'], ['item' => '   ']]], 'agenda.1.item'],
            'agenda item with nothing to see' => [['agenda' => [['item' => "\u{FE0F}"]]], 'agenda.0.item'],
            'place with nothing to see' => [['place' => "\u{0301}"], 'place'],
            'agenda item too long' => [['agenda' => [['item' => str_repeat('a', AssemblyRules::AGENDA_ITEM_MAX_LENGTH + 1)]]], 'agenda.0.item'],
            'agenda item with a line break' => [['agenda' => [['item' => "Lectura\ndel acta"]]], 'agenda.0.item'],
            'status unknown' => [['status' => 'postponed'], 'status'],
            'cancelled from the form' => [['status' => AssemblyStatus::Cancelled->value], 'status'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidInput')]
    public function test_it_refuses_invalid_input(array $override, string $field): void
    {
        Livewire::test(CreateAssembly::class)
            ->fillForm($this->valid($override))
            ->call('create')
            ->assertHasFormErrors([$field]);

        $this->assertSame(0, AssemblyModel::query()->count());
    }

    public function test_the_agenda_is_bounded(): void
    {
        $items = array_map(static fn (int $n): string => 'Punto '.$n, range(1, AssemblyRules::AGENDA_MAX_ITEMS + 1));

        Livewire::test(CreateAssembly::class)
            ->fillForm($this->valid(['agenda' => $this->agenda($items)]))
            ->call('create')
            ->assertHasFormErrors(['agenda']);

        Livewire::test(CreateAssembly::class)
            ->fillForm($this->valid(['agenda' => $this->agenda(array_slice($items, 0, AssemblyRules::AGENDA_MAX_ITEMS))]))
            ->call('create')
            ->assertHasNoFormErrors();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function storageZones(): iterable
    {
        yield 'dates kept in UTC' => ['UTC'];
        yield 'dates kept in Madrid' => ['Europe/Madrid'];
    }

    #[DataProvider('storageZones')]
    public function test_the_second_call_is_optional_and_always_after_the_first(string $zone): void
    {
        $this->storeDatesIn($zone);
        Livewire::test(CreateAssembly::class)->fillForm($this->valid())->call('create')->assertHasNoFormErrors();
        $this->assertNull(AssemblyModel::query()->sole()->second_call_at);

        foreach (['2027-03-01 18:30:00', '2027-03-01 19:00:00', '2027-02-28 20:00:00'] as $tooSoon) {
            Livewire::test(CreateAssembly::class)
                ->fillForm($this->valid(['second_call_at' => $tooSoon]))
                ->call('create')
                ->assertHasFormErrors(['second_call_at'])
                ->assertHasNoFormErrors(['held_at'])
                ->assertSee('La segunda convocatoria tiene que ser posterior a la primera.');
        }
        $this->assertSame(1, AssemblyModel::query()->count());

        Livewire::test(CreateAssembly::class)
            ->fillForm($this->valid(['second_call_at' => '2027-03-01 19:30:00']))
            ->call('create')
            ->assertHasNoFormErrors();
        $assembly = AssemblyModel::query()->whereNotNull('second_call_at')->sole();
        $this->assertSame('2027-03-01 18:30:00', $assembly->second_call_at?->setTimezone('UTC')->format('Y-m-d H:i:s'));

        // Putting off the first one past it asks to look at it again
        Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])
            ->assertSet('data.second_call_at', '2027-03-01 19:30:00')
            ->fillForm(['held_at' => '2027-03-01 20:00:00'])
            ->call('save')
            ->assertHasFormErrors(['second_call_at']);
        $this->assertSame('2027-03-01 18:00:00', $assembly->refresh()->held_at->setTimezone('UTC')->format('Y-m-d H:i:s'));

        Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])
            ->fillForm(['held_at' => '2027-03-08 19:00:00', 'second_call_at' => '2027-03-08 19:30:00'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSet('data.second_call_at', '2027-03-08 19:30:00')
            ->fillForm(['second_call_at' => null])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertNull($assembly->refresh()->second_call_at);
    }

    /**
     * Instants are compared, not what is written: on the night the clocks go forward 01:45 and 03:00
     * are fifteen minutes apart, and on the one they go back 01:45 and 03:00 are over two hours apart.
     */
    #[DataProvider('storageZones')]
    public function test_the_second_call_across_a_clock_change(string $zone): void
    {
        $this->storeDatesIn($zone);

        foreach ([['2027-03-28', 15], ['2027-10-31', 135]] as [$day, $minutes]) {
            Livewire::test(CreateAssembly::class)
                ->fillForm($this->valid(['held_at' => $day.' 01:45:00', 'second_call_at' => $day.' 03:00:00']))
                ->call('create')
                ->assertHasNoFormErrors();
            $assembly = AssemblyModel::query()->sole();
            $this->assertSame($minutes, (int) $assembly->held_at->diffInMinutes($assembly->second_call_at), $day);

            Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])
                ->assertSet('data.held_at', $day.' 01:45:00')
                ->assertSet('data.second_call_at', $day.' 03:00:00')
                ->fillForm(['held_at' => $day.' 03:00:00'])
                ->call('save')
                ->assertHasFormErrors(['second_call_at']);
            $assembly->delete();
        }
    }

    /**
     * Times the clocks skip or repeat, typed in the field itself: 02:30 on the night they go forward is
     * 03:30, and on the one they go back it is the second of the two. What is saved is what is read back.
     */
    #[DataProvider('storageZones')]
    public function test_a_second_call_at_a_time_the_clocks_skip_or_repeat(string $zone): void
    {
        $this->storeDatesIn($zone);

        foreach ([['2027-03-28', '03:30', 45], ['2027-10-31', '02:30', 105]] as [$day, $written, $minutes]) {
            Livewire::test(CreateAssembly::class)
                ->fillForm($this->valid(['held_at' => $day.' 01:45:00', 'second_call_at' => $day.' 02:30:00']))
                ->call('create')
                ->assertHasNoFormErrors();
            $assembly = AssemblyModel::query()->sole();
            $this->assertSame($written, app(TimezoneServiceInterface::class)->format($assembly->second_call_at ?? now(), 'H:i'), $day);
            $this->assertSame($minutes, (int) $assembly->held_at->diffInMinutes($assembly->second_call_at), $day);

            $before = $assembly->second_call_at;
            Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])
                ->assertSet('data.second_call_at', $day.' '.$written.':00')
                ->fillForm(['place' => 'Otro local'])
                ->call('save')
                ->assertHasNoFormErrors();
            $this->assertEquals($before, $assembly->refresh()->second_call_at);
            $assembly->delete();
        }
    }

    /**
     * A puts both calls off a week, B, with the form open from before, changes only the place
     */
    public function test_an_older_form_never_parts_the_two_calls(): void
    {
        $assembly = $this->assembly(['second_call_at' => '2027-03-01 18:30:00']);
        $older = Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()]);
        $assembly->update(['held_at' => '2027-03-08 18:00:00', 'second_call_at' => '2027-03-08 18:30:00']);

        $older->fillForm(['place' => 'Otro local'])->call('save')->assertHasNoFormErrors()
            ->assertSet('data.held_at', '2027-03-08 19:00:00')
            ->assertSet('data.second_call_at', '2027-03-08 19:30:00');

        $assembly->refresh();
        $this->assertSame('Otro local', $assembly->place);
        $this->assertSame(['2027-03-08 18:00', '2027-03-08 18:30'], array_map(
            static fn (?Carbon $date): ?string => $date?->setTimezone('UTC')->format('Y-m-d H:i'),
            [$assembly->held_at, $assembly->second_call_at],
        ));
    }

    /**
     * With only the second one changed it no longer fits: nothing is saved, the form shows the first
     * date there is now, and what was typed is still what is saved next.
     */
    public function test_a_second_call_that_no_longer_fits_the_first_one_put_off_meanwhile_is_refused(): void
    {
        $assembly = $this->assembly(['second_call_at' => '2027-03-01 18:30:00']);
        $older = Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()]);
        $assembly->update(['held_at' => '2027-03-08 18:00:00', 'second_call_at' => '2027-03-08 18:30:00']);

        $older->fillForm(['second_call_at' => '2027-03-01 20:00:00', 'place' => 'Otro local'])->call('save')
            ->assertHasFormErrors(['second_call_at'])
            ->assertSet('data.held_at', '2027-03-08 19:00:00')
            ->assertSet('data.second_call_at', '2027-03-01 20:00:00');
        $this->assertSame('Local social', AssemblyModel::query()->findOrFail($assembly->id)->place);

        $older->fillForm(['held_at' => '2027-03-01 19:00:00'])->call('save')->assertHasNoFormErrors();
        $assembly->refresh();
        $this->assertSame('2027-03-01 18:00', $assembly->held_at->setTimezone('UTC')->format('Y-m-d H:i'));
        $this->assertSame('2027-03-01 19:00', $assembly->second_call_at?->setTimezone('UTC')->format('Y-m-d H:i'));
    }

    /**
     * Refused once, the date typed is put back as it was when the page was opened: that is a change
     * too, since another page has moved it since, and it is saved instead of parting the two calls.
     */
    public function test_a_date_put_back_after_a_refusal_is_still_a_change(): void
    {
        $assembly = $this->assembly(['second_call_at' => '2027-03-01 18:30:00']);
        $older = Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()]);
        $assembly->update(['held_at' => '2027-03-08 18:00:00', 'second_call_at' => '2027-03-08 18:30:00']);

        $older->fillForm(['second_call_at' => '2027-03-01 20:00:00'])->call('save')->assertHasFormErrors(['second_call_at']);
        $older->fillForm(['held_at' => '2027-03-01 19:00:00', 'second_call_at' => '2027-03-01 19:30:00'])->call('save')
            ->assertHasNoFormErrors()
            ->assertSet('data.held_at', '2027-03-01 19:00:00')
            ->assertSet('data.second_call_at', '2027-03-01 19:30:00');

        $assembly->refresh();
        $this->assertSame('2027-03-01 18:00', $assembly->held_at->setTimezone('UTC')->format('Y-m-d H:i'));
        $this->assertSame('2027-03-01 18:30', $assembly->second_call_at?->setTimezone('UTC')->format('Y-m-d H:i'));
    }

    /**
     * What is typed is compared with what is stored now, not with what the page was opened with: a
     * first call after the old second one fits once another page has put that one off.
     */
    public function test_the_rules_compare_with_the_dates_stored_now(): void
    {
        $assembly = $this->assembly(['second_call_at' => '2027-03-01 18:30:00', 'proposals_until' => '2027-02-20']);
        $older = Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()]);
        $assembly->update(['second_call_at' => '2027-03-02 18:00:00', 'proposals_until' => '2027-02-10']);

        $older->fillForm(['held_at' => '2027-03-01 20:00:00'])->call('save')
            ->assertHasNoFormErrors()
            ->assertSet('data.second_call_at', '2027-03-02 19:00:00')
            ->assertSchemaStateSet(['proposals_until' => '2027-02-10']);

        $assembly->refresh();
        $this->assertSame('2027-03-01 19:00', $assembly->held_at->setTimezone('UTC')->format('Y-m-d H:i'));
        $this->assertSame('2027-03-02 18:00', $assembly->second_call_at?->setTimezone('UTC')->format('Y-m-d H:i'));
        $this->assertSame('2027-02-10', $assembly->proposals_until?->format('Y-m-d'));
    }

    public function test_the_optional_dates_have_a_named_button_that_empties_them(): void
    {
        $assembly = $this->assembly(['second_call_at' => '2027-03-01 18:30:00', 'proposals_until' => '2027-02-20']);
        $second = TestAction::make('clear_second_call_at')->schemaComponent('second_call_at');
        $until = TestAction::make('clear_proposals_until')->schemaComponent('proposals_until');

        Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])
            ->assertActionHasLabel($second, 'Quitar la segunda convocatoria')
            ->assertActionHasLabel($until, 'Quitar el último día para proponer puntos')
            // The focus goes to the field when the button goes
            ->assertSeeHtml("querySelector('.fi-fo-date-time-picker-trigger')?.focus()")
            ->callAction($second)
            ->callAction($until)
            ->assertSchemaStateSet(['second_call_at' => null, 'proposals_until' => null])
            ->assertActionHidden($second)
            ->assertActionHidden($until)
            ->call('save')
            ->assertHasNoFormErrors();

        $assembly->refresh();
        $this->assertNull($assembly->second_call_at);
        $this->assertNull($assembly->proposals_until);
    }

    /**
     * Somebody else sets it while this form is open: saving another field leaves it as they set it,
     * unless the date this form leaves is not before it.
     */
    public function test_an_older_form_leaves_the_second_call_somebody_else_set(): void
    {
        $assembly = $this->assembly();
        $stored = static fn (): ?string => AssemblyModel::query()->findOrFail($assembly->id)->second_call_at?->setTimezone('UTC')->format('Y-m-d H:i');
        $page = Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()]);
        $assembly->update(['second_call_at' => '2027-03-01 18:30:00']);

        $page->fillForm(['place' => 'Otro local'])->call('save')->assertHasNoFormErrors()
            // The page then shows it
            ->assertSet('data.second_call_at', '2027-03-01 19:30:00');
        $this->assertSame('2027-03-01 18:30', $stored());

        $older = Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])->fillForm(['held_at' => '2027-03-01 19:15:00']);
        $assembly->refresh()->update(['second_call_at' => '2027-03-01 18:10:00']);
        $older->call('save')
            ->assertHasFormErrors(['second_call_at'])
            ->assertSet('data.second_call_at', '2027-03-01 19:10:00');
        $this->assertSame('18:00', AssemblyModel::query()->findOrFail($assembly->id)->held_at->setTimezone('UTC')->format('H:i'));
        $this->assertSame('2027-03-01 18:10', $stored());

        // Changed here, it is this one that counts
        $older->fillForm(['second_call_at' => '2027-03-01 20:00:00'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('2027-03-01 19:00', $stored());
    }

    public function test_the_table_writes_the_second_call_with_its_date_only_on_another_day(): void
    {
        $same = $this->assembly(['second_call_at' => '2027-03-01 18:30:00']);
        $other = $this->assembly(['second_call_at' => '2027-03-02 18:00:00']);
        $none = $this->assembly();

        Livewire::test(ListAssemblies::class)
            ->assertTableColumnStateSet('second_call_at', '19:30', $same)
            ->assertTableColumnStateSet('second_call_at', '02/03/2027 19:00', $other)
            ->assertTableColumnStateSet('second_call_at', null, $none);
    }

    /**
     * The last day to propose items: a calendar day, never after the assembly's own in the display
     * zone (00:30 in Madrid is still the day before in UTC).
     */
    public function test_the_last_day_for_proposals_is_optional_and_never_after_the_assembly(): void
    {
        Livewire::test(CreateAssembly::class)->fillForm($this->valid())->call('create')->assertHasNoFormErrors();
        $this->assertNull(AssemblyModel::query()->sole()->proposals_until);

        $late = ['held_at' => '2027-03-02 00:30:00'];
        Livewire::test(CreateAssembly::class)
            ->fillForm($this->valid([...$late, 'proposals_until' => '2027-03-03']))
            ->call('create')
            ->assertHasFormErrors(['proposals_until']);
        $this->assertSame(1, AssemblyModel::query()->count());

        Livewire::test(CreateAssembly::class)
            ->fillForm($this->valid([...$late, 'proposals_until' => '2027-03-02']))
            ->call('create')
            ->assertHasNoFormErrors();
        $assembly = AssemblyModel::query()->whereNotNull('proposals_until')->sole();
        $this->assertSame('2027-03-02', $assembly->proposals_until?->format('Y-m-d'));

        // Bringing the assembly forward asks to look at the day again
        Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])
            ->assertSchemaStateSet(['proposals_until' => '2027-03-02'])
            ->fillForm(['held_at' => '2027-02-25 19:00:00'])
            ->call('save')
            ->assertHasFormErrors(['proposals_until']);

        Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])
            ->fillForm(['proposals_until' => null])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertNull($assembly->refresh()->proposals_until);
    }

    /**
     * Somebody else sets it while this form is open: saving another field leaves it as they set it,
     * unless the assembly this form leaves is before that day.
     */
    public function test_an_older_form_leaves_the_last_day_somebody_else_set(): void
    {
        $assembly = $this->assembly();
        $page = Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()]);
        $until = static fn (): ?string => AssemblyModel::query()->findOrFail($assembly->id)->proposals_until?->format('Y-m-d');
        $assembly->update(['proposals_until' => '2027-02-28']);

        $page->fillForm(['place' => 'Otro local'])->call('save')->assertHasNoFormErrors()
            // The page then shows it
            ->assertSchemaStateSet(['proposals_until' => '2027-02-28']);
        $this->assertSame('2027-02-28', $until());

        $older = Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()]);
        $assembly->refresh()->update(['proposals_until' => '2027-03-01']);
        $older->fillForm(['held_at' => '2027-02-28 19:00:00'])->call('save')
            ->assertHasFormErrors(['proposals_until'])
            ->assertSchemaStateSet(['proposals_until' => '2027-03-01']);
        $this->assertSame('2027-03-01', AssemblyModel::query()->findOrFail($assembly->id)->held_at->format('Y-m-d'));
        $this->assertSame('2027-03-01', $until());

        // Changed here, it is this one that counts
        $older->fillForm(['proposals_until' => '2027-02-27'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('2027-02-27', $until());
    }

    /**
     * It is read in the proposals' block, so it changes neither the date of the assembly's nor the
     * file of whoever has it in their calendar.
     */
    public function test_the_last_day_for_proposals_is_no_change_of_the_assembly_for_the_members(): void
    {
        $assembly = $this->assembly();
        $changedAt = $assembly->visible_changed_at;
        $this->travel(2)->days();

        $assembly->update(['proposals_until' => '2027-02-20']);

        $this->assertEquals($changedAt, $assembly->refresh()->visible_changed_at);
        $this->assertSame(0, $assembly->schedule_sequence);
    }

    public function test_the_notice_is_chosen_among_the_notices_of_the_archive_published_or_not(): void
    {
        $published = $this->document(['type' => DocumentType::Notices->value, 'title' => 'Convocatoria publicada', 'document_date' => '2027-02-01']);
        $draft = $this->document(['type' => DocumentType::Notices->value, 'title' => 'Convocatoria en borrador', 'status' => DocumentStatus::Draft->value, 'document_date' => '2027-02-10']);
        $minutes = $this->document(['type' => DocumentType::Minutes->value, 'title' => 'Acta']);

        $field = $this->field(Livewire::test(CreateAssembly::class)->instance(), 'notice_document_id');
        $this->assertInstanceOf(Select::class, $field);
        $options = $field->getOptions();

        $this->assertSame([$draft->id, $published->id], array_keys($options), 'Newest first');
        $this->assertSame('Convocatoria en borrador (10/02/2027, borrador)', $options[$draft->id]);
        $this->assertSame('Convocatoria publicada (01/02/2027)', $options[$published->id]);
        $this->assertArrayNotHasKey($minutes->id, $options);
    }

    public function test_a_forged_notice_that_is_not_a_notice_is_refused(): void
    {
        $minutes = $this->document(['type' => DocumentType::Minutes->value]);

        foreach ([$minutes->id, '00000000-0000-4000-8000-000000000000', 'not-a-uuid'] as $forged) {
            Livewire::test(CreateAssembly::class)
                ->fillForm($this->valid(['notice_document_id' => $forged]))
                ->call('create')
                ->assertHasFormErrors(['notice_document_id']);
        }

        $this->assertSame(0, AssemblyModel::query()->count());
    }

    public function test_an_assembly_whose_notice_changed_type_since_can_still_be_edited(): void
    {
        $notice = $this->document(['type' => DocumentType::Notices->value]);
        $assembly = $this->assembly(['notice_document_id' => $notice->id]);
        $notice->update(['type' => DocumentType::Other->value]);

        Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])
            ->fillForm(['place' => 'Otro local'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($notice->id, $assembly->refresh()->notice_document_id);
    }

    public function test_deleting_the_notice_leaves_the_assembly_without_it(): void
    {
        $notice = $this->document(['type' => DocumentType::Notices->value]);
        $assembly = $this->assembly(['notice_document_id' => $notice->id]);

        $notice->delete();

        $this->assertNull($assembly->refresh()->notice_document_id);
    }

    public function test_the_form_offers_called_and_held_and_cancelled_only_for_a_cancelled_assembly(): void
    {
        $create = $this->field(Livewire::test(CreateAssembly::class)->instance(), 'status');
        $this->assertInstanceOf(ToggleButtons::class, $create);
        $this->assertSame([AssemblyStatus::Called->value, AssemblyStatus::Held->value], array_keys($create->getOptions()));

        $cancelled = $this->assembly(['status' => AssemblyStatus::Cancelled->value]);
        $edit = $this->field(Livewire::test(EditAssembly::class, ['record' => $cancelled->getKey()])->instance(), 'status');
        $this->assertInstanceOf(ToggleButtons::class, $edit);
        $this->assertSame(
            [AssemblyStatus::Called->value, AssemblyStatus::Held->value, AssemblyStatus::Cancelled->value],
            array_keys($edit->getOptions()),
        );
    }

    public function test_a_cancelled_assembly_can_be_called_again_or_kept_cancelled_from_the_form(): void
    {
        $cancelled = $this->assembly(['status' => AssemblyStatus::Cancelled->value]);

        Livewire::test(EditAssembly::class, ['record' => $cancelled->getKey()])
            ->fillForm(['place' => 'Otro local'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(AssemblyStatus::Cancelled, $cancelled->refresh()->status);

        Livewire::test(EditAssembly::class, ['record' => $cancelled->getKey()])
            ->fillForm(['status' => AssemblyStatus::Called->value])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(AssemblyStatus::Called, $cancelled->refresh()->status);
    }

    public function test_cancelling_asks_for_the_box_and_only_a_called_assembly_is_cancelled(): void
    {
        $called = $this->assembly();
        $held = $this->assembly(['status' => AssemblyStatus::Held->value]);

        Livewire::test(ListAssemblies::class)
            ->callAction(TestAction::make(AssemblyResource::CANCEL_ACTION)->table($called), data: ['confirmation' => false])
            ->assertHasFormErrors(['confirmation' => 'accepted']);
        $this->assertSame(AssemblyStatus::Called, $called->refresh()->status);

        Livewire::test(ListAssemblies::class)
            ->callAction(TestAction::make(AssemblyResource::CANCEL_ACTION)->table($called), data: ['confirmation' => true])
            ->assertNotified();
        $this->assertSame(AssemblyStatus::Cancelled, $called->refresh()->status);

        $list = Livewire::test(ListAssemblies::class)->instance();
        $this->assertInstanceOf(ListAssemblies::class, $list);
        $action = $list->getTable()->getAction(AssemblyResource::CANCEL_ACTION);
        $this->assertNotNull($action);
        $this->assertTrue($action->record($held)->isHidden());
        $this->assertTrue($action->record(AssemblyModel::query()->findOrFail($called->id))->isHidden());
    }

    public function test_the_form_never_cancels_a_called_assembly(): void
    {
        $called = $this->assembly();

        Livewire::test(EditAssembly::class, ['record' => $called->getKey()])
            ->fillForm(['status' => AssemblyStatus::Cancelled->value])
            ->call('save')
            ->assertHasFormErrors(['status']);

        $this->assertSame(AssemblyStatus::Called, $called->refresh()->status);
    }

    /**
     * A opens the form of a called assembly, B cancels it from the table, A saves: the other
     * changes are kept, the assembly stays cancelled and A is told.
     */
    public function test_saving_an_older_form_never_calls_again_an_assembly_cancelled_meanwhile(): void
    {
        $assembly = $this->assembly();
        $page = Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()]);

        AssemblyModel::query()->whereKey($assembly->id)->update(['status' => AssemblyStatus::Cancelled->value]);

        $page->fillForm(['place' => 'Otro local'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSet('data.status', AssemblyStatus::Cancelled->value);

        $assembly->refresh();
        $this->assertSame('Otro local', $assembly->place);
        $this->assertSame(AssemblyStatus::Cancelled, $assembly->status);
    }

    public function test_a_status_change_on_an_older_form_is_not_applied_and_the_person_is_told(): void
    {
        $assembly = $this->assembly(['held_at' => '2026-03-01 18:00:00']);
        $page = Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()]);

        AssemblyModel::query()->whereKey($assembly->id)->update(['status' => AssemblyStatus::Cancelled->value]);

        $page->fillForm(['status' => AssemblyStatus::Held->value])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified(__('transparency::messages.assemblies.status_changed_meanwhile'));

        $this->assertSame(AssemblyStatus::Cancelled, $assembly->refresh()->status);
    }

    public function test_a_status_changed_by_the_form_itself_is_saved(): void
    {
        $assembly = $this->assembly(['held_at' => '2026-03-01 18:00:00']);

        Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])
            ->fillForm(['status' => AssemblyStatus::Held->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(AssemblyStatus::Held, $assembly->refresh()->status);
    }

    /**
     * Held at 19:00 in Madrid (18:00 UTC): not a minute before, whatever the storage zone says.
     */
    public function test_only_an_assembly_already_started_can_be_marked_as_held(): void
    {
        $assembly = $this->assembly(['held_at' => '2027-03-01 18:00:00']);

        $this->travelTo(Carbon::parse('2027-03-01 17:59:00', 'UTC'));
        Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])
            ->fillForm(['status' => AssemblyStatus::Held->value])
            ->call('save')
            ->assertHasFormErrors(['status'])
            ->assertSee(__('transparency::messages.assemblies.validation.held_not_started'));
        Livewire::test(CreateAssembly::class)
            ->fillForm($this->valid(['held_at' => '2027-03-01 19:00:00', 'status' => AssemblyStatus::Held->value]))
            ->call('create')
            ->assertHasFormErrors(['status']);
        $this->assertSame(AssemblyStatus::Called, AssemblyModel::query()->sole()->status);

        $this->travelTo(Carbon::parse('2027-03-01 18:00:00', 'UTC'));
        Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])
            ->fillForm(['status' => AssemblyStatus::Held->value])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(AssemblyStatus::Held, $assembly->refresh()->status);
    }

    public function test_a_held_assembly_cannot_be_moved_to_a_date_to_come(): void
    {
        $this->travelTo(Carbon::parse('2027-02-15 12:00:00', 'UTC'));
        $held = $this->assembly(['held_at' => '2027-02-01 18:00:00', 'status' => AssemblyStatus::Held->value]);

        Livewire::test(EditAssembly::class, ['record' => $held->getKey()])
            ->fillForm(['held_at' => '2027-03-01 19:00:00'])
            ->call('save')
            ->assertHasFormErrors(['status']);

        $this->assertSame('2027-02-01 18:00:00', $held->refresh()->held_at->setTimezone('UTC')->format('Y-m-d H:i:s'));
    }

    /**
     * A opens the form of a called assembly, B marks it as held, A puts it off: nothing is saved.
     */
    public function test_an_older_form_cannot_put_off_an_assembly_marked_as_held_meanwhile(): void
    {
        $this->travelTo(Carbon::parse('2027-02-15 12:00:00', 'UTC'));
        $assembly = $this->assembly(['held_at' => '2027-02-01 18:00:00']);
        $page = Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()]);
        AssemblyModel::query()->whereKey($assembly->id)->update(['status' => AssemblyStatus::Held->value]);

        $page->fillForm(['held_at' => '2027-03-01 19:00:00', 'place' => 'Otro local'])
            ->call('save')
            ->assertHasFormErrors(['status']);

        $assembly->refresh();
        $this->assertSame('2027-02-01', $assembly->held_at->toDateString());
        $this->assertSame('Local social', $assembly->place);
    }

    public function test_deleting_says_what_happens_to_the_minutes_linked(): void
    {
        $without = $this->assembly();
        $one = $this->assembly();
        $two = $this->assembly();
        $minutes = $this->document(['assembly_id' => $one->id]);
        $this->document(['assembly_id' => $two->id]);
        $this->document(['assembly_id' => $two->id, 'status' => DocumentStatus::Draft->value]);

        $texts = array_map(function (AssemblyModel $assembly): string {
            $page = Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])->mountAction(DeleteAction::class)->instance();
            $this->assertInstanceOf(EditAssembly::class, $page);
            $description = $page->getMountedAction()?->getModalDescription();
            $this->assertIsString($description);

            return $description;
        }, [$without, $one, $two]);

        $this->assertStringNotContainsString('acta', $texts[0]);
        $this->assertStringContainsString('Su acta no se borra', $texts[1]);
        $this->assertStringContainsString('Sus 2 actas no se borran', $texts[2]);

        Livewire::test(EditAssembly::class, ['record' => $one->getKey()])->callAction(DeleteAction::class, data: ['confirmation' => true]);
        $this->assertModelMissing($one);
        $this->assertNull($minutes->refresh()->assembly_id);
    }

    public function test_cancelling_is_refused_while_impersonating_in_read_only_mode(): void
    {
        $called = $this->assembly();
        $manager = $this->userWith(TransparencyPermissions::MANAGE);
        $manager->forceFill(['display_name' => 'Marta'])->save();
        $this->actingAs($manager);
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $manager, ImpersonationMode::ReadOnly, 'log-id');

        Livewire::test(EditAssembly::class, ['record' => $called->getKey()])
            ->callAction(AssemblyResource::CANCEL_ACTION, data: ['confirmation' => true])
            ->assertNotified(__('filament.impersonation_read_only.refused', ['name' => 'Marta']));

        $this->assertSame(AssemblyStatus::Called, $called->refresh()->status);
    }

    public function test_cancelling_from_the_edit_page_asks_for_the_box_too(): void
    {
        $called = $this->assembly();

        Livewire::test(EditAssembly::class, ['record' => $called->getKey()])
            ->callAction(AssemblyResource::CANCEL_ACTION, data: ['confirmation' => false])
            ->assertHasFormErrors(['confirmation' => 'accepted']);
        $this->assertSame(AssemblyStatus::Called, $called->refresh()->status);

        Livewire::test(EditAssembly::class, ['record' => $called->getKey()])
            ->callAction(AssemblyResource::CANCEL_ACTION, data: ['confirmation' => true]);
        $this->assertSame(AssemblyStatus::Cancelled, $called->refresh()->status);
    }

    public function test_deleting_asks_for_the_box(): void
    {
        $assembly = $this->assembly();

        Livewire::test(ListAssemblies::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($assembly), data: ['confirmation' => false])
            ->assertHasFormErrors(['confirmation' => 'accepted']);
        $this->assertModelExists($assembly);

        Livewire::test(ListAssemblies::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($assembly), data: ['confirmation' => true])
            ->assertNotified();
        $this->assertModelMissing($assembly);
    }

    public function test_the_list_filters_by_status_kind_and_whether_it_is_still_to_come(): void
    {
        $this->travelTo(Carbon::parse('2027-02-15 12:00:00', 'UTC'));
        $upcoming = $this->assembly(['held_at' => '2027-03-01 18:00:00']);
        $past = $this->assembly(['held_at' => '2026-03-01 18:00:00', 'status' => AssemblyStatus::Held->value]);
        $cancelled = $this->assembly(['held_at' => '2027-04-01 18:00:00', 'status' => AssemblyStatus::Cancelled->value, 'kind' => AssemblyKind::Extraordinary->value]);

        Livewire::test(ListAssemblies::class)
            ->assertCanSeeTableRecords([$cancelled, $upcoming, $past], inOrder: true)
            ->filterTable('status', AssemblyStatus::Held->value)
            ->assertCanSeeTableRecords([$past])
            ->assertCanNotSeeTableRecords([$upcoming, $cancelled])
            ->removeTableFilters()
            ->filterTable('kind', AssemblyKind::Extraordinary->value)
            ->assertCanSeeTableRecords([$cancelled])
            ->assertCanNotSeeTableRecords([$upcoming, $past])
            ->removeTableFilters()
            ->filterTable('when', 'upcoming')
            ->assertCanSeeTableRecords([$upcoming, $cancelled])
            ->assertCanNotSeeTableRecords([$past])
            ->filterTable('when', 'past')
            ->assertCanSeeTableRecords([$past])
            ->assertCanNotSeeTableRecords([$upcoming, $cancelled]);
    }

    /**
     * The same cut as the portal: from the start of today in the display zone. At 00:30 in Madrid
     * (22:30 UTC the day before), 23:00 yesterday is past and 00:10 today is still to come.
     */
    public function test_the_upcoming_filter_counts_from_the_start_of_the_display_day(): void
    {
        $this->travelTo(Carbon::parse('2027-06-15 00:30:00', 'Europe/Madrid'));
        $yesterday = $this->assembly(['held_at' => '2027-06-14 21:00:00']);
        $today = $this->assembly(['held_at' => '2027-06-14 22:10:00']);

        Livewire::test(ListAssemblies::class)
            ->filterTable('when', 'upcoming')
            ->assertCanSeeTableRecords([$today])
            ->assertCanNotSeeTableRecords([$yesterday])
            ->filterTable('when', 'past')
            ->assertCanSeeTableRecords([$yesterday])
            ->assertCanNotSeeTableRecords([$today]);
    }

    /**
     * The day of the second call decides while the assembly is called, for the filter and for the
     * warning above the table; once held or cancelled, only its own date.
     */
    public function test_the_last_call_decides_whether_a_called_assembly_is_still_to_come(): void
    {
        $dates = ['held_at' => '2027-03-01 18:00:00', 'second_call_at' => '2027-03-04 18:00:00'];
        $called = $this->assembly($dates);
        $held = $this->assembly([...$dates, 'status' => AssemblyStatus::Held->value]);
        $cancelled = $this->assembly([...$dates, 'status' => AssemblyStatus::Cancelled->value]);
        $alone = $this->assembly(['held_at' => '2027-03-01 18:00:00']);

        $this->travelTo(Carbon::parse('2027-03-04 23:59:00', 'Europe/Madrid'));
        Livewire::test(ListAssemblies::class)
            ->filterTable('when', 'upcoming')
            ->assertCanSeeTableRecords([$called])
            ->assertCanNotSeeTableRecords([$held, $cancelled, $alone])
            ->filterTable('when', 'past')
            ->assertCanSeeTableRecords([$held, $cancelled, $alone])
            ->assertCanNotSeeTableRecords([$called]);
        $this->assertSame([$alone->id], AssemblyResource::pastStillCalled()->modelKeys());

        // It could be marked as held since its first call
        Livewire::test(EditAssembly::class, ['record' => $called->getKey()])
            ->assertActionVisible(AssemblyResource::ADD_MINUTES_ACTION)
            ->fillForm(['status' => AssemblyStatus::Held->value])
            ->call('save')
            ->assertHasNoFormErrors();
        $called->refresh()->update(['status' => AssemblyStatus::Called]);

        $this->travelTo(Carbon::parse('2027-03-05 00:00:00', 'Europe/Madrid'));
        $this->assertEqualsCanonicalizing([$alone->id, $called->id], AssemblyResource::pastStillCalled()->modelKeys());
    }

    public function test_the_list_searches_by_place(): void
    {
        $local = $this->assembly(['place' => 'Local social']);
        $library = $this->assembly(['place' => 'Biblioteca municipal']);

        Livewire::test(ListAssemblies::class)
            ->searchTable('Biblio')
            ->assertCanSeeTableRecords([$library])
            ->assertCanNotSeeTableRecords([$local]);
    }

    public function test_the_global_search_looks_at_the_place_and_the_link_and_names_the_assembly_by_kind_and_date(): void
    {
        $assembly = $this->assembly(['held_at' => '2027-03-01 18:00:00', 'kind' => AssemblyKind::Extraordinary->value]);

        $this->assertSame(['place', 'online_url'], AssemblyResource::getGloballySearchableAttributes());
        $this->assertSame('Asamblea general extraordinaria del 01/03/2027 19:00', AssemblyResource::getGlobalSearchResultTitle($assembly));
    }

    public function test_the_resource_declares_what_the_panel_search_looks_at(): void
    {
        $this->assertPanelResourcesDeclareGlobalSearch('Modules\\Transparency\\');
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function valid(array $override = []): array
    {
        return array_merge([
            'kind' => AssemblyKind::Ordinary->value,
            'held_at' => '2027-03-01 19:00:00',
            'place' => 'Local social',
            'online_url' => null,
            'agenda' => $this->agenda(['Lectura del acta anterior']),
            'notice_document_id' => null,
            'status' => AssemblyStatus::Called->value,
        ], $override);
    }

    /**
     * The agenda as the form holds it: one row per item
     *
     * @param  list<string>  $items
     * @return list<array{item: string}>
     */
    private function agenda(array $items): array
    {
        return array_map(static fn (string $item): array => ['item' => $item], $items);
    }

    private function picker(object $page): DateTimePicker
    {
        $picker = $this->field($page, 'held_at');
        $this->assertInstanceOf(DateTimePicker::class, $picker);

        return $picker;
    }

    private function field(object $page, string $name): Field
    {
        $this->assertTrue(method_exists($page, 'getSchema'));
        $form = $page->getSchema('form');
        $this->assertInstanceOf(Schema::class, $form);
        $field = $form->getFlatFields(withHidden: true)[$name] ?? null;
        $this->assertInstanceOf(Field::class, $field);

        return $field;
    }
}
