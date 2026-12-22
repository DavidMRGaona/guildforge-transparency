<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Filament\Actions\RowDetailsAction;
use App\Filament\Support\PanelNavigationGroup;
use DateTimeImmutable;
use Filament\Actions\ActionGroup;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Enums\RuleVersionRefusal;
use Modules\Transparency\Domain\Enums\RuleVersionStatus;
use Modules\Transparency\Domain\Exceptions\RuleVersionRefusedException;
use Modules\Transparency\Filament\Resources\RuleVersionResource;
use Modules\Transparency\Filament\Resources\RuleVersionResource\Pages\CreateRuleVersion;
use Modules\Transparency\Filament\Resources\RuleVersionResource\Pages\EditRuleVersion;
use Modules\Transparency\Filament\Resources\RuleVersionResource\Pages\ListRuleVersions;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyPermissions;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Tests\Support\Filament\AssertsGlobalSearchConvention;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Asociación → Transparencia → Normas de la asociación»: the versions of the statutes and the
 * internal rules, behind `transparency.manage`. The text is pasted whole and the panel shows what
 * was recognised before it is kept; status changes go through dialogs, those that cannot be undone
 * with a box to tick.
 */
final class RuleVersionResourceTest extends ModuleTestCase
{
    use ActsWithTransparencyPermissions;
    use AssertsGlobalSearchConvention;
    use CreatesRuleVersions;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(new DateTimeImmutable('2027-03-10 12:00:00'));
        $this->registerOnAdminPanel([RuleVersionResource::class]);
    }

    /**
     * The panel finds module resources under src/Filament/Resources by itself.
     */
    public function test_the_resource_sits_under_the_portal_entry(): void
    {
        $this->assertSame(PanelNavigationGroup::Association->getLabel(), RuleVersionResource::getNavigationGroup());
        // Under the portal's entry, the documents' resource: same text and group, read from it
        $this->assertSame('Transparencia', RuleVersionResource::getNavigationParentItem());
        $this->assertSame(TransparencyDocumentResource::getNavigationLabel(), RuleVersionResource::getNavigationParentItem());
        $this->assertSame(TransparencyDocumentResource::getNavigationGroup(), RuleVersionResource::getNavigationGroup());
        $this->assertSame(10, RuleVersionResource::getNavigationSort());
        $this->assertSame('Normas de la asociación', RuleVersionResource::getNavigationLabel());
        $this->assertSame('normas-de-la-asociacion', RuleVersionResource::getSlug());
    }

    public function test_the_resource_declares_what_the_panel_search_looks_at(): void
    {
        $this->assertPanelResourcesDeclareGlobalSearch('Modules\\Transparency\\');
        $this->assertSame(['name'], RuleVersionResource::getGloballySearchableAttributes());
    }

    public function test_only_the_module_permission_opens_it(): void
    {
        $this->actingAs($this->panelAccountWith(['modules.configure']));
        $this->assertFalse(RuleVersionResource::canViewAny());
        Livewire::test(ListRuleVersions::class)->assertForbidden();

        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $this->assertTrue(RuleVersionResource::canViewAny());
        Livewire::test(ListRuleVersions::class)->assertOk();
    }

    public function test_the_table_fits_narrow_screens(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $this->draft(RuleKind::Statutes);
        $list = Livewire::test(ListRuleVersions::class)->instance();
        $this->assertInstanceOf(ListRuleVersions::class, $list);
        $table = $list->getTable();

        $visibleFrom = array_map(static fn (Column $column): ?string => $column->getVisibleFrom(), $table->getColumns());
        $this->assertSame(['name' => null, 'kind' => 'sm', 'status' => null, 'date' => 'md', 'articles_count' => 'xl', 'updated_at' => '2xl'], $visibleFrom);
        $name = $table->getColumn('name');
        $this->assertInstanceOf(TextColumn::class, $name);
        $this->assertTrue($name->canWrap());

        $actions = $table->getRecordActions();
        $this->assertCount(1, $actions);
        $this->assertInstanceOf(ActionGroup::class, $actions[0]);
        $this->assertSame(RowDetailsAction::NAME, array_key_first($actions[0]->getFlatActions()));
    }

    public function test_pasting_a_text_shows_what_was_recognised_and_creates_a_draft(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $text = "ESTATUTOS\nTÍTULO I. GENERAL\nArtículo 1. Nombre.\nSe llama <b>Ejemplo</b>.\nArtículo 2. Domicilio.\nCalle Mayor.";

        Livewire::test(CreateRuleVersion::class)
            ->fillForm(['kind' => RuleKind::Statutes->value, 'name' => 'Estatutos de 2027', 'source_text' => $text])
            ->assertSee('Se han reconocido 2 artículos en 1 apartado.')
            ->assertSee('Artículo 1')
            ->assertSee('Título I. GENERAL')
            // What was written is shown as text
            ->assertSee('Se llama &lt;b&gt;Ejemplo&lt;/b&gt;.', false)
            ->assertSee('No forma parte de ningún artículo y no se guardará')
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $version = RuleVersionModel::query()->sole();
        $this->assertSame(RuleVersionStatus::Draft, $version->status);
        $this->assertSame(2, $version->articles()->count());
    }

    public function test_a_text_without_articles_is_not_kept(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));

        Livewire::test(CreateRuleVersion::class)
            ->fillForm(['kind' => RuleKind::InternalRules->value, 'name' => 'Normas', 'source_text' => 'Un párrafo sin artículos.'])
            ->assertSee('No se ha reconocido ningún artículo')
            ->call('create')
            ->assertHasFormErrors(['source_text']);

        $this->assertSame(0, RuleVersionModel::query()->count());
    }

    public function test_internal_rules_are_read_with_norms_and_rules(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));

        Livewire::test(CreateRuleVersion::class)
            ->fillForm(['kind' => RuleKind::InternalRules->value, 'name' => 'Normas del local', 'source_text' => "Norma 1.ª Horario.\nAbre por la tarde.\nNorma 2.ª Llaves.\nLas guarda la junta."])
            ->assertSee('Se han reconocido 2 artículos.')
            ->assertSee('Regla 1.')
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(['Norma 1', 'Norma 2'], RuleVersionModel::query()->sole()->articles()->pluck('label')->all());
    }

    public function test_a_name_already_used_for_the_kind_is_refused_on_its_field(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $this->draft(RuleKind::Statutes, name: 'Estatutos de 2027');

        Livewire::test(CreateRuleVersion::class)
            ->fillForm(['kind' => RuleKind::Statutes->value, 'name' => 'Estatutos de 2027', 'source_text' => $this->ruleText()])
            ->call('create')
            ->assertHasFormErrors(['name']);

        $this->assertSame(1, RuleVersionModel::query()->count());
    }

    public function test_a_version_proposed_meanwhile_asks_for_its_assembly_date_on_the_field(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $id = $this->draft(RuleKind::Statutes);
        $page = Livewire::test(EditRuleVersion::class, ['record' => $id]);

        // Proposed from somewhere else while the form was open: it has no assembly date yet
        app(RuleVersionServiceInterface::class)->propose($id, new DateTimeImmutable('2027-04-20'));

        $page->fillForm(['name' => 'Otro nombre'])
            ->call('save')
            ->assertHasFormErrors(['assembly_on'])
            ->assertFormFieldVisible('assembly_on');

        $this->assertNotSame('Otro nombre', RuleVersionModel::query()->findOrFail($id)->name);
    }

    public function test_a_refusal_about_a_field_the_form_does_not_show_comes_as_a_notice(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $id = $this->draft(RuleKind::Statutes);
        // A draft's form has no dates: a refusal about one has nowhere to be shown
        $service = $this->createStub(RuleVersionServiceInterface::class);
        $service->method('update')->willThrowException(new RuleVersionRefusedException(RuleVersionRefusal::AssemblyDateMissing));
        $this->app->instance(RuleVersionServiceInterface::class, $service);

        Livewire::test(EditRuleVersion::class, ['record' => $id])
            ->fillForm(['name' => 'Otro nombre'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified(RuleVersionRefusal::AssemblyDateMissing->message());
    }

    public function test_the_page_explains_how_to_paste_the_text_only_while_it_can_change(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $draft = $this->draft(RuleKind::Statutes);
        $inForce = $this->inForce(RuleKind::InternalRules, '2026-01-10');

        Livewire::test(EditRuleVersion::class, ['record' => $draft])
            ->assertSee('Pega el texto completo')
            ->assertSee('Revísalo antes de guardar');
        Livewire::test(EditRuleVersion::class, ['record' => $inForce])
            ->assertSee(__('transparency::messages.rules.resource.helpers.text_locked'))
            ->assertDontSee('Pega el texto completo')
            ->assertDontSee('Revísalo antes de guardar');
    }

    public function test_the_text_of_a_version_in_force_is_locked_and_its_dates_are_corrected(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $version = RuleVersionModel::query()->findOrFail($this->inForce(RuleKind::Statutes, '2026-05-01'));

        Livewire::test(EditRuleVersion::class, ['record' => $version->id])
            ->assertFormFieldDisabled('source_text')
            ->assertFormFieldDisabled('kind')
            ->assertFormFieldVisible('registered_on')
            ->assertFormFieldHidden('assembly_on')
            ->fillForm(['name' => 'Estatutos vigentes', 'approved_on' => '2026-04-30', 'registered_on' => '2026-03-01'])
            ->call('save')
            ->assertHasFormErrors(['registered_on']);

        Livewire::test(EditRuleVersion::class, ['record' => $version->id])
            ->fillForm(['name' => 'Estatutos vigentes', 'approved_on' => '2026-04-30', 'registered_on' => '2026-06-01'])
            ->call('save')
            ->assertHasNoFormErrors();

        $version->refresh();
        $this->assertSame('Estatutos vigentes', $version->name);
        $this->assertSame('2026-06-01', $version->registered_on?->format('Y-m-d'));
    }

    public function test_internal_rules_have_no_registration_date(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $version = $this->inForce(RuleKind::InternalRules, '2026-05-01');

        Livewire::test(EditRuleVersion::class, ['record' => $version])->assertFormFieldHidden('registered_on');
    }

    public function test_a_draft_is_proposed_for_an_assembly_and_withdrawn(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $id = $this->draft(RuleKind::Statutes);

        Livewire::test(EditRuleVersion::class, ['record' => $id])
            ->assertActionHidden('withdraw')
            ->callAction('propose', ['assembly_on' => null])
            ->assertHasActionErrors(['assembly_on'])
            // The dialog stays open with the error: the date is given there
            ->setActionData(['assembly_on' => '2027-04-20'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame(RuleVersionStatus::Proposed, RuleVersionModel::query()->findOrFail($id)->status);

        Livewire::test(EditRuleVersion::class, ['record' => $id])
            ->assertActionHidden('propose')
            ->callAction('withdraw');

        $this->assertSame(RuleVersionStatus::Draft, RuleVersionModel::query()->findOrFail($id)->status);
    }

    public function test_bringing_a_version_into_force_needs_the_box_and_repeals_the_current_one(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $current = $this->inForce(RuleKind::Statutes, '2020-06-01', name: 'Estatutos de 2020');
        $new = $this->proposed(RuleKind::Statutes, '2027-03-01');

        $page = Livewire::test(EditRuleVersion::class, ['record' => $new])->mountAction('bringIntoForce');
        // Filament 5 draws the dialog outside the component's HTML: its text is read from the action
        $edit = $page->instance();
        $this->assertInstanceOf(EditRuleVersion::class, $edit);
        $description = $edit->getMountedAction()?->getModalDescription();
        $this->assertIsString($description);
        $this->assertStringContainsString('«Estatutos de 2020», pasará a derogada', $description);
        $page->setActionData(['approved_on' => '2027-03-01', 'confirmation' => false])
            ->callMountedAction()
            ->assertHasActionErrors(['confirmation']);
        $this->assertSame(RuleVersionStatus::Proposed, RuleVersionModel::query()->findOrFail($new)->status);

        $page->setActionData(['approved_on' => '2027-03-01', 'confirmation' => true])->callMountedAction()->assertHasNoActionErrors();

        $this->assertSame(RuleVersionStatus::InForce, RuleVersionModel::query()->findOrFail($new)->status);
        $this->assertSame(RuleVersionStatus::Repealed, RuleVersionModel::query()->findOrFail($current)->status);
    }

    public function test_a_refused_change_says_why_and_changes_nothing(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $this->inForce(RuleKind::Statutes, '2025-01-10');
        $old = $this->draft(RuleKind::Statutes);

        Livewire::test(EditRuleVersion::class, ['record' => $old])
            ->callAction('bringIntoForce', ['approved_on' => '2024-01-10', 'confirmation' => true])
            ->assertNotified(RuleVersionRefusal::OlderThanTheVersionInForce->message());

        $this->assertSame(RuleVersionStatus::Draft, RuleVersionModel::query()->findOrFail($old)->status);
    }

    public function test_a_version_in_force_is_repealed_with_the_box(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $id = $this->inForce(RuleKind::InternalRules, '2025-01-10');

        Livewire::test(EditRuleVersion::class, ['record' => $id])
            ->assertActionHidden('bringIntoForce')
            ->assertActionHidden('delete')
            ->callAction('repeal', ['repealed_on' => '2027-03-01', 'confirmation' => false])
            ->assertHasActionErrors(['confirmation'])
            ->setActionData(['repealed_on' => '2027-03-01', 'confirmation' => true])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame(RuleVersionStatus::Repealed, RuleVersionModel::query()->findOrFail($id)->status);
    }

    public function test_an_old_version_is_recorded_as_repealed(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $id = $this->draft(RuleKind::Statutes);

        Livewire::test(EditRuleVersion::class, ['record' => $id])
            ->callAction('recordAsRepealed', ['approved_on' => '2005-03-01', 'repealed_on' => '2020-06-01', 'confirmation' => true])
            ->assertHasNoActionErrors();

        $version = RuleVersionModel::query()->findOrFail($id);
        $this->assertSame(RuleVersionStatus::Repealed, $version->status);
        $this->assertSame('2020-06-01', $version->repealed_on?->format('Y-m-d'));
    }

    public function test_a_draft_is_deleted_with_the_box(): void
    {
        $this->actingAs($this->panelAccountWith([TransparencyPermissions::MANAGE]));
        $id = $this->draft(RuleKind::Statutes);

        Livewire::test(EditRuleVersion::class, ['record' => $id])
            ->callAction('delete', ['confirmation' => false])
            ->assertHasActionErrors(['confirmation'])
            ->setActionData(['confirmation' => true])
            ->callMountedAction();

        $this->assertNull(RuleVersionModel::query()->find($id));
    }

    public function test_the_policy_keeps_what_was_in_force(): void
    {
        $manager = $this->panelAccountWith([TransparencyPermissions::MANAGE]);
        $other = $this->panelAccountWith(['modules.configure']);
        $draft = RuleVersionModel::query()->findOrFail($this->draft(RuleKind::Statutes));
        $inForce = RuleVersionModel::query()->findOrFail($this->inForce(RuleKind::Statutes, '2025-01-10'));

        $this->assertTrue($manager->can('delete', $draft));
        $this->assertFalse($manager->can('delete', $inForce));
        $this->assertFalse($manager->can('deleteAny', RuleVersionModel::class));
        $this->assertTrue($manager->can('update', $inForce));
        $this->assertFalse($other->can('update', $draft));
        $this->assertFalse($other->can('create', RuleVersionModel::class));
    }
}
