<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\DTOs\DocumentTypeDataDTO;
use Modules\Transparency\Application\Services\DocumentTypeServiceInterface;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Filament\Resources\AssemblyResource;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\EditAssembly;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\ListAssemblies;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\CreateTransparencyDocument;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyPermissions;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Añadir acta» from an assembly opens the form of a new document with the kind and the assembly
 * chosen, both checked on the server since they come in the address; and the list of assemblies
 * says which past ones are still marked as called.
 */
final class AssemblyMinutesPanelTest extends ModuleTestCase
{
    use ActsWithTransparencyPermissions;
    use CreatesAssemblies;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private const string PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-04-10 12:00:00', 'UTC'));
        $this->registerOnAdminPanel([AssemblyResource::class, TransparencyDocumentResource::class]);
        $this->actingAs($this->userWith(TransparencyPermissions::MANAGE));
    }

    /**
     * @return iterable<string, array{string, AssemblyStatus, bool}>
     */
    public static function assemblies(): iterable
    {
        yield 'held' => ['2027-04-01 17:00:00', AssemblyStatus::Held, true];
        yield 'past and still called' => ['2027-04-01 17:00:00', AssemblyStatus::Called, true];
        yield 'started a moment ago' => ['2027-04-10 11:59:00', AssemblyStatus::Called, true];
        yield 'still to come' => ['2027-04-10 12:01:00', AssemblyStatus::Called, false];
        yield 'cancelled' => ['2027-04-01 17:00:00', AssemblyStatus::Cancelled, false];
    }

    #[DataProvider('assemblies')]
    public function test_it_is_offered_for_an_assembly_held_or_past(string $heldAt, AssemblyStatus $status, bool $offered): void
    {
        $assembly = $this->assembly(['held_at' => $heldAt, 'status' => $status->value]);

        $list = Livewire::test(ListAssemblies::class);
        $page = Livewire::test(EditAssembly::class, ['record' => $assembly->id]);
        $inTable = TestAction::make(AssemblyResource::ADD_MINUTES_ACTION)->table($assembly);

        if ($offered) {
            $list->assertActionVisible($inTable)->assertActionHasUrl($inTable, $this->addressFor($assembly));
            $page->assertActionVisible(AssemblyResource::ADD_MINUTES_ACTION)->assertActionHasUrl(AssemblyResource::ADD_MINUTES_ACTION, $this->addressFor($assembly));
        } else {
            $list->assertActionHidden($inTable);
            $page->assertActionHidden(AssemblyResource::ADD_MINUTES_ACTION);
        }
    }

    public function test_it_is_offered_under_any_name_and_only_while_the_minutes_are_used(): void
    {
        $assembly = $this->assembly(['held_at' => '2027-04-01 17:00:00', 'status' => AssemblyStatus::Held->value]);
        $inTable = TestAction::make(AssemblyResource::ADD_MINUTES_ACTION)->table($assembly);
        $types = app(DocumentTypeServiceInterface::class);

        $types->update('minutes', DocumentTypeDataDTO::fromInput('Libro', 'Libros', false));
        Livewire::test(ListAssemblies::class)->assertActionVisible($inTable)->assertActionHasUrl($inTable, $this->addressFor($assembly));

        $types->stopUsing('minutes');
        Livewire::test(ListAssemblies::class)->assertActionHidden($inTable);
    }

    public function test_it_is_offered_only_to_whoever_may_add_documents(): void
    {
        $assembly = $this->assembly(['held_at' => '2027-04-01 17:00:00', 'status' => AssemblyStatus::Held->value]);
        Gate::before(static fn (UserModel $user, string $ability, array $arguments): ?bool => $ability === 'create' && $arguments === [TransparencyDocumentModel::class] ? false : null);

        Livewire::test(ListAssemblies::class)->assertActionHidden(TestAction::make(AssemblyResource::ADD_MINUTES_ACTION)->table($assembly));
        Livewire::test(EditAssembly::class, ['record' => $assembly->id])->assertActionHidden(AssemblyResource::ADD_MINUTES_ACTION);
        Livewire::withQueryParams($this->queryFor($assembly->id))->test(CreateTransparencyDocument::class)->assertForbidden();
    }

    public function test_the_form_opens_with_the_minutes_and_the_assembly_chosen_and_saves_them_linked(): void
    {
        // Livewire's temporary uploads are dated by the real clock
        $this->travelBack();
        $assembly = $this->assembly(['held_at' => '2026-04-01 17:00:00', 'status' => AssemblyStatus::Held->value]);

        Livewire::withQueryParams($this->queryFor(strtoupper($assembly->id)))
            ->test(CreateTransparencyDocument::class)
            ->assertNotNotified()
            ->assertSchemaStateSet(['type' => DocumentType::Minutes->value, 'assembly_id' => $assembly->id, 'status' => DocumentStatus::Draft->value])
            ->fillForm([
                'title' => 'Acta de abril',
                'document_date' => '2026-04-01',
                'file' => UploadedFile::fake()->createWithContent('acta.pdf', self::PDF),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $minutes = TransparencyDocumentModel::query()->sole();
        $this->assertSame(DocumentType::Minutes->value, $minutes->type);
        $this->assertSame($assembly->id, $minutes->assembly_id);
        $this->assertSame(DocumentStatus::Draft, $minutes->status);
    }

    public function test_an_assembly_that_cannot_take_minutes_is_not_chosen_and_the_person_is_told(): void
    {
        $cancelled = $this->assembly(['held_at' => '2027-04-01 17:00:00', 'status' => AssemblyStatus::Cancelled->value]);

        foreach ([$cancelled->id, '00000000-0000-4000-8000-000000000000', 'not-a-uuid', ['a' => 'b']] as $forged) {
            Livewire::withQueryParams(['tipo' => 'minutes', 'asamblea' => $forged])
                ->test(CreateTransparencyDocument::class)
                ->assertOk()
                ->assertSchemaStateSet(['type' => DocumentType::Minutes->value, 'assembly_id' => null])
                ->assertNotified(__('transparency::messages.documents.refusals.assembly_not_found'));
        }
    }

    public function test_a_kind_that_does_not_exist_or_takes_no_assembly_chooses_none(): void
    {
        $assembly = $this->assembly(['held_at' => '2027-04-01 17:00:00', 'status' => AssemblyStatus::Held->value]);

        foreach ([['tipo' => 'secret'], ['tipo' => ['minutes']], []] as $query) {
            Livewire::withQueryParams([...$query, 'asamblea' => $assembly->id])
                ->test(CreateTransparencyDocument::class)
                ->assertOk()
                ->assertNotNotified()
                ->assertSet('data.type', null)
                ->assertSet('data.assembly_id', null);
        }

        Livewire::withQueryParams(['tipo' => 'notices', 'asamblea' => $assembly->id])
            ->test(CreateTransparencyDocument::class)
            ->assertSet('data.type', DocumentType::Notices->value)
            ->assertSet('data.assembly_id', null);
    }

    public function test_the_list_names_and_links_the_past_assemblies_still_called(): void
    {
        $past = $this->assembly(['held_at' => '2027-04-01 17:00:00']);
        $older = $this->assembly(['held_at' => '2026-03-01 17:00:00']);
        $this->assembly(['held_at' => '2025-03-01 17:00:00', 'status' => AssemblyStatus::Held->value]);
        $this->assembly(['held_at' => '2024-03-01 17:00:00', 'status' => AssemblyStatus::Cancelled->value]);
        // Today's stays in the portal as the next one until the day ends
        $this->assembly(['held_at' => '2027-04-10 08:00:00']);

        Livewire::test(ListAssemblies::class)
            ->assertSee('2 asambleas ya pasadas siguen como convocadas')
            ->assertSeeInOrder([
                AssemblyResource::getUrl('edit', ['record' => $past]), 'Asamblea general ordinaria del 01/04/2027 19:00',
                AssemblyResource::getUrl('edit', ['record' => $older]), 'Asamblea general ordinaria del 01/03/2026 18:00',
            ]);
    }

    public function test_the_warning_goes_once_they_are_held_or_cancelled(): void
    {
        $past = $this->assembly(['held_at' => '2027-04-01 17:00:00']);

        Livewire::test(ListAssemblies::class)
            ->assertSee('Una asamblea ya pasada sigue como convocada')
            ->assertSee('Los socios no la ven')
            ->callAction(TestAction::make(AssemblyResource::CANCEL_ACTION)->table($past), data: ['confirmation' => true])
            ->assertDontSee('Una asamblea ya pasada sigue como convocada');

        $past->update(['status' => AssemblyStatus::Held->value]);

        Livewire::test(ListAssemblies::class)->assertDontSee('ya pasada');
    }

    public function test_the_warning_links_five_at_most_and_the_list_of_all_of_them(): void
    {
        $assemblies = array_map(fn (int $day): AssemblyModel => $this->assembly(['held_at' => "2027-03-0{$day} 17:00:00"]), range(1, 6));
        $all = 'Ver las 6 asambleas';

        DB::enableQueryLog();
        $page = Livewire::test(ListAssemblies::class)->assertSee('6 asambleas ya pasadas siguen como convocadas')->assertSee($all);
        $reads = array_filter(DB::getQueryLog(), static fn (array $query): bool => preg_match('/from "transparency_assemblies" where "status" = \\? and "held_at" < \\?/', $query['query']) === 1);
        DB::disableQueryLog();

        $this->assertCount(1, $reads);
        $html = $page->html();
        $linked = array_filter($assemblies, static fn (AssemblyModel $assembly): bool => str_contains($html, 'Asamblea general ordinaria del '.$assembly->held_at->format('d/m/Y')));
        // The newest five; the first of March is only in the list
        $this->assertSame([1, 2, 3, 4, 5], array_keys($linked));

        // Its address opens the list with those and nothing else
        $held = $this->assembly(['held_at' => '2027-03-07 17:00:00', 'status' => AssemblyStatus::Held->value]);
        $address = ListAssemblies::stillCalledUrl();
        $this->assertStringContainsString(e($address), $html);
        parse_str((string) parse_url($address, PHP_URL_QUERY), $query);
        Livewire::withQueryParams($query)->test(ListAssemblies::class)
            ->assertCanSeeTableRecords($assemblies)
            ->assertCanNotSeeTableRecords([$held]);

        $assemblies[0]->update(['status' => AssemblyStatus::Held->value]);
        Livewire::test(ListAssemblies::class)->assertDontSee('Ver las');
    }

    /**
     * @return array{tipo: string, asamblea: string}
     */
    private function queryFor(string $assemblyId): array
    {
        return ['tipo' => 'minutes', 'asamblea' => $assemblyId];
    }

    private function addressFor(AssemblyModel $assembly): string
    {
        return TransparencyDocumentResource::getUrl('create', $this->queryFor($assembly->id));
    }
}
