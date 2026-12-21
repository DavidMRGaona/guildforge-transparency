<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Filament\Support\PanelNavigationGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Filament\Resources\GrantResource;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\CreateGrant;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\EditGrant;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\ListGrants;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyPermissions;
use Modules\Transparency\Tests\Support\CreatesGrants;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Filament\AssertsGlobalSearchConvention;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Asociación → Transparencia → Subvenciones»: written with `transparency.manage` and nothing
 * else; amounts typed in euros and stored as exact cents.
 */
final class GrantResourceTest extends ModuleTestCase
{
    use ActsWithTransparencyPermissions;
    use AssertsGlobalSearchConvention;
    use CreatesGrants;
    use CreatesTransparencyDocuments;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([GrantResource::class]);
        $this->actingAs($this->userWith(TransparencyPermissions::MANAGE));
    }

    public function test_it_is_a_child_of_the_transparency_entry_in_the_association_group(): void
    {
        $this->assertSame(PanelNavigationGroup::Association->getLabel(), GrantResource::getNavigationGroup());
        $this->assertSame(TransparencyDocumentResource::getNavigationLabel(), GrantResource::getNavigationParentItem());
        $this->assertSame(TransparencyDocumentResource::getNavigationGroup(), GrantResource::getNavigationGroup());
        $this->assertSame('Subvenciones', GrantResource::getNavigationLabel());
        $this->assertSame('subvención', GrantResource::getModelLabel());
        $this->assertSame('subvenciones', GrantResource::getPluralModelLabel());
        $this->assertSame('subvenciones', GrantResource::getSlug());
        $this->assertSame(40, GrantResource::getNavigationSort());
    }

    public function test_without_the_permission_nothing_is_reachable(): void
    {
        $grant = $this->grant('Ayuntamiento', 2025, 100000);
        $this->actingAs($this->userWith());

        $this->assertFalse(GrantResource::canViewAny());
        $this->assertFalse(GrantResource::canCreate());
        $this->assertFalse(GrantResource::canEdit($grant));
        $this->assertFalse(GrantResource::canDelete($grant));
        Livewire::test(ListGrants::class)->assertForbidden();
        Livewire::test(CreateGrant::class)->assertForbidden();
        Livewire::test(EditGrant::class, ['record' => $grant->getKey()])->assertForbidden();
    }

    public function test_managing_the_portal_gives_every_ability(): void
    {
        $grant = $this->grant('Ayuntamiento', 2025, 100000);

        $this->assertTrue(GrantResource::canViewAny());
        $this->assertTrue(GrantResource::canCreate());
        $this->assertTrue(GrantResource::canEdit($grant));
        $this->assertTrue(GrantResource::canDelete($grant));
        $this->assertFalse(GrantResource::canDeleteAny(), 'Deleted one at a time, with its confirmation');
    }

    public function test_the_list_filters_by_year_and_searches_by_grantor_and_purpose(): void
    {
        $old = $this->grant('Diputación', 2023, 50000, ['purpose' => 'Dinamización juvenil']);
        $new = $this->grant('Ayuntamiento', 2025, 100000, ['purpose' => 'Local de ensayo']);

        Livewire::test(ListGrants::class)
            ->assertCanSeeTableRecords([$new, $old], inOrder: true)
            ->filterTable('year', '2023')
            ->assertCanSeeTableRecords([$old])
            ->assertCanNotSeeTableRecords([$new])
            ->resetTableFilters()
            ->searchTable('Ayunta')
            ->assertCanSeeTableRecords([$new])
            ->assertCanNotSeeTableRecords([$old])
            ->searchTable('juvenil')
            ->assertCanSeeTableRecords([$old])
            ->assertCanNotSeeTableRecords([$new]);
    }

    public function test_the_panel_search_looks_at_grantor_and_purpose(): void
    {
        $this->assertSame(['grantor', 'purpose'], GrantResource::getGloballySearchableAttributes());
        $this->assertPanelResourcesDeclareGlobalSearch('Modules\\Transparency\\');
    }

    public function test_it_creates_a_grant_storing_euros_as_exact_cents(): void
    {
        $resolution = $this->document(['title' => 'Resolución de concesión']);

        Livewire::test(CreateGrant::class)
            ->fillForm([
                'grantor' => '  Ayuntamiento ',
                'purpose' => 'Local de ensayo',
                'year' => 2025,
                'awarded_cents' => '1234,56',
                'received_cents' => '19.99',
                'resolution_document_id' => $resolution->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $grant = GrantModel::query()->sole();
        $this->assertSame('Ayuntamiento', $grant->grantor);
        $this->assertSame(123456, $grant->awarded_cents);
        $this->assertSame(1999, $grant->received_cents, '19,99 € is 1999 cents, not 1998 by a float');
        $this->assertSame($resolution->id, $grant->resolution_document_id);
    }

    public function test_the_received_amount_and_the_resolution_are_optional(): void
    {
        Livewire::test(CreateGrant::class)
            ->fillForm(['grantor' => 'Ayuntamiento', 'purpose' => 'Local', 'year' => 2025, 'awarded_cents' => '500'])
            ->call('create')
            ->assertHasNoFormErrors();

        $grant = GrantModel::query()->sole();
        $this->assertSame(50000, $grant->awarded_cents);
        $this->assertNull($grant->received_cents);
        $this->assertNull($grant->resolution_document_id);
    }

    public function test_the_form_shows_the_cents_as_euros_and_saving_them_again_changes_nothing(): void
    {
        $grant = $this->grant('Ayuntamiento', 2025, 123456, ['received_cents' => 1999]);

        Livewire::test(EditGrant::class, ['record' => $grant->getKey()])
            ->assertFormSet(['awarded_cents' => '1234,56', 'received_cents' => '19,99'])
            ->call('save')
            ->assertHasNoFormErrors();

        $grant->refresh();
        $this->assertSame(123456, $grant->awarded_cents);
        $this->assertSame(1999, $grant->received_cents);
    }

    public function test_the_received_amount_can_be_cleared(): void
    {
        $grant = $this->grant('Ayuntamiento', 2025, 100000, ['received_cents' => 50000]);

        Livewire::test(EditGrant::class, ['record' => $grant->getKey()])
            ->fillForm(['received_cents' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($grant->refresh()->received_cents);
    }

    public function test_the_received_amount_may_be_zero(): void
    {
        Livewire::test(CreateGrant::class)
            ->fillForm(['grantor' => 'A', 'purpose' => 'B', 'year' => 2025, 'awarded_cents' => '100', 'received_cents' => '0'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(0, GrantModel::query()->sole()->received_cents);
    }

    public function test_the_resolution_options_say_title_type_date_and_draft(): void
    {
        $published = $this->document(['title' => 'Concesión', 'document_date' => '2026-03-15']);
        $draft = $this->document(['title' => 'Borrador de resolución', 'document_date' => '2026-04-01', 'status' => DocumentStatus::Draft->value]);

        $form = Livewire::test(CreateGrant::class);

        $page = $form->instance();
        $this->assertInstanceOf(CreateGrant::class, $page);
        $select = null;
        foreach ($page->getSchema('form')?->getFlatComponents() ?? [] as $component) {
            if ($component instanceof Select && $component->getName() === 'resolution_document_id') {
                $select = $component;
            }
        }
        $this->assertInstanceOf(Select::class, $select);
        $options = $select->getOptions();
        $this->assertSame('Concesión · Acta de asamblea · 15/03/2026', $options[$published->id]);
        $this->assertSame('Borrador de resolución · Acta de asamblea · 01/04/2026 (borrador)', $options[$draft->id]);
    }

    public function test_the_panel_amounts_follow_the_application_language(): void
    {
        $this->grant('Ayuntamiento', 2025, 123456, ['received_cents' => 5]);

        app()->setLocale('es');
        $this->assertStringContainsString('1.234,56 €', $this->amountsOnTheList());

        app()->setLocale('en');
        $this->assertStringContainsString('€1,234.56', $this->amountsOnTheList());
    }

    private function amountsOnTheList(): string
    {
        $page = Livewire::test(ListGrants::class)->instance();
        $this->assertInstanceOf(ListGrants::class, $page);
        $grant = GrantModel::query()->sole();
        $column = $page->getTable()->getColumn('awarded_cents');
        $this->assertNotNull($column);

        return (string) $column->record($grant)->getState();
    }

    public function test_the_received_amount_may_equal_the_awarded_one_but_not_pass_it(): void
    {
        Livewire::test(CreateGrant::class)
            ->fillForm(['grantor' => 'A', 'purpose' => 'B', 'year' => 2025, 'awarded_cents' => '100,00', 'received_cents' => '100'])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(CreateGrant::class)
            ->fillForm(['grantor' => 'A', 'purpose' => 'B', 'year' => 2025, 'awarded_cents' => '100,00', 'received_cents' => '100,01'])
            ->call('create')
            ->assertHasFormErrors(['received_cents']);

        $this->assertSame(1, GrantModel::query()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): array
    {
        return [
            'grantor missing' => [['grantor' => ''], 'grantor'],
            'grantor too long' => [['grantor' => str_repeat('a', 151)], 'grantor'],
            'grantor blank' => [['grantor' => '   '], 'grantor'],
            'purpose missing' => [['purpose' => ''], 'purpose'],
            'purpose too long' => [['purpose' => str_repeat('a', 251)], 'purpose'],
            'purpose with a control character' => [['purpose' => "Ayuda\x07"], 'purpose'],
            'year missing' => [['year' => null], 'year'],
            'year too early' => [['year' => 1899], 'year'],
            'year too far ahead' => [['year' => 2999], 'year'],
            'awarded missing' => [['awarded_cents' => ''], 'awarded_cents'],
            'awarded zero' => [['awarded_cents' => '0,00'], 'awarded_cents'],
            'awarded negative' => [['awarded_cents' => '-10'], 'awarded_cents'],
            'awarded with three decimals' => [['awarded_cents' => '10,123'], 'awarded_cents'],
            'awarded with thousands separators' => [['awarded_cents' => '1.000,00'], 'awarded_cents'],
            'awarded with letters' => [['awarded_cents' => 'diez'], 'awarded_cents'],
            'awarded too large' => [['awarded_cents' => '12345678901'], 'awarded_cents'],
            'received negative' => [['received_cents' => '-1'], 'received_cents'],
            'received with three decimals' => [['received_cents' => '1,001'], 'received_cents'],
            'received above awarded' => [['awarded_cents' => '10', 'received_cents' => '11'], 'received_cents'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidInput')]
    public function test_it_refuses_invalid_input(array $override, string $field): void
    {
        Livewire::test(CreateGrant::class)
            ->fillForm(array_merge([
                'grantor' => 'Ayuntamiento',
                'purpose' => 'Local de ensayo',
                'year' => 2025,
                'awarded_cents' => '1000',
            ], $override))
            ->call('create')
            ->assertHasFormErrors([$field]);

        $this->assertSame(0, GrantModel::query()->count());
    }

    public function test_it_refuses_a_resolution_that_is_not_a_document(): void
    {
        Livewire::test(CreateGrant::class)
            ->fillForm([
                'grantor' => 'Ayuntamiento',
                'purpose' => 'Local',
                'year' => 2025,
                'awarded_cents' => '10',
                'resolution_document_id' => '00000000-0000-4000-8000-000000000000',
            ])
            ->call('create')
            ->assertHasFormErrors(['resolution_document_id']);

        $this->assertSame(0, GrantModel::query()->count());
    }

    public function test_deleting_a_grant_asks_for_the_box_and_keeps_the_resolution_document(): void
    {
        $document = $this->document();
        $grant = $this->grant('Ayuntamiento', 2025, 100000, ['resolution_document_id' => $document->id]);

        Livewire::test(ListGrants::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($grant), data: ['confirmation' => false])
            ->assertHasFormErrors(['confirmation' => 'accepted']);
        $this->assertModelExists($grant);

        Livewire::test(ListGrants::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($grant), data: ['confirmation' => true])
            ->assertNotified();
        $this->assertModelMissing($grant);
        $this->assertModelExists($document);
    }

    public function test_deleting_the_resolution_document_only_drops_the_link(): void
    {
        $document = $this->document();
        $grant = $this->grant('Ayuntamiento', 2025, 100000, ['resolution_document_id' => $document->id]);

        $document->delete();

        $this->assertModelExists($grant);
        $this->assertNull($grant->refresh()->resolution_document_id);
    }
}
