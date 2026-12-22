<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Transparency\Domain\Enums\AssemblyNoticeKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Filament\Resources\AssemblyResource;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\CreateAssembly;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\EditAssembly;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\ListAssemblies;
use Modules\Transparency\Filament\Resources\RuleVersionResource;
use Modules\Transparency\Filament\Resources\RuleVersionResource\Pages\EditRuleVersion;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\CreateTransparencyDocument;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\EditTransparencyDocument;
use Modules\Transparency\Filament\Support\SilentNotice;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\Notifications\AssemblyNotification;
use Modules\Transparency\Notifications\PublicationsNotification;
use Modules\Transparency\Tests\Support\BuildsMembers;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\Tests\Support\RunsMemberNotices;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The notices as the panel gives them: every way of publishing, calling, changing and cancelling
 * tells the members, unless its box «sin avisar» is ticked.
 */
final class MemberNoticesPanelTest extends ModuleTestCase
{
    use BuildsMembers;
    use CreatesAssemblies;
    use CreatesRuleVersions;
    use CreatesTransparencyDocuments;
    use RunsMemberNotices;

    private const string PDF = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private UserModel $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([AssemblyResource::class, TransparencyDocumentResource::class, RuleVersionResource::class]);
        $this->actingAs($this->manager());
        $this->keepNoticeJobs();
        $this->member = $this->member();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function box(): iterable
    {
        yield 'telling the members' => [false];
        yield 'silently' => [true];
    }

    #[DataProvider('box')]
    public function test_creating_a_document_already_published(bool $silently): void
    {
        // The real clock, stopped: under a later one Livewire drops the upload as an old temporary file
        Carbon::setTestNow();
        Carbon::setTestNow(Carbon::now()->startOfSecond());

        Livewire::test(CreateTransparencyDocument::class)
            ->assertFormFieldHidden(SilentNotice::FIELD)
            ->fillForm([
                'title' => 'Presupuesto',
                'type' => DocumentType::Other->value,
                'document_date' => '2026-01-15',
                'status' => DocumentStatus::Published->value,
                'file' => UploadedFile::fake()->createWithContent('a.pdf', self::PDF),
            ])
            ->assertFormFieldVisible(SilentNotice::FIELD)
            ->fillForm([SilentNotice::FIELD => $silently])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->after(10);

        $this->assertCount($silently ? 0 : 1, $this->noticesTo($this->member, PublicationsNotification::class));
    }

    #[DataProvider('box')]
    public function test_publishing_a_draft(bool $silently): void
    {
        $document = $this->document(['type' => DocumentType::Other->value, 'status' => DocumentStatus::Draft->value]);

        Livewire::test(EditTransparencyDocument::class, ['record' => $document->id])
            ->assertFormFieldHidden(SilentNotice::FIELD)
            ->fillForm(['status' => DocumentStatus::Published->value])
            ->fillForm([SilentNotice::FIELD => $silently])
            ->call('save')
            ->assertHasNoFormErrors()
            // Published already: there is nothing to tell any more
            ->assertFormFieldHidden(SilentNotice::FIELD);
        $this->after(10);

        $this->assertCount($silently ? 0 : 1, $this->noticesTo($this->member, PublicationsNotification::class));
    }

    #[DataProvider('box')]
    public function test_proposing_and_bringing_into_force(bool $silently): void
    {
        $id = $this->draft(RuleKind::Statutes);
        $page = Livewire::test(EditRuleVersion::class, ['record' => $id])
            ->callAction('propose', ['assembly_on' => '2027-01-20', SilentNotice::FIELD => $silently])
            ->assertHasNoActionErrors();
        $this->after(10);

        $page->callAction('bringIntoForce', ['approved_on' => '2027-01-20', SilentNotice::FIELD => $silently, 'confirmation' => true])
            ->assertHasNoActionErrors();
        $this->after(10);

        $this->assertCount($silently ? 0 : 2, $this->noticesTo($this->member, PublicationsNotification::class));
    }

    #[DataProvider('box')]
    public function test_calling_an_assembly(bool $silently): void
    {
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(CreateAssembly::class)
            ->fillForm([
                'kind' => 'ordinary',
                'held_at' => '2027-03-01 19:00:00',
                'place' => 'Local social',
                'agenda' => [['item' => 'Cuentas']],
                'status' => AssemblyStatus::Called->value,
                SilentNotice::FIELD => $silently,
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $undoRepeaterFake();
        $this->after(10);

        $this->assertSame($silently ? [] : [AssemblyNoticeKind::Called], $this->told());
    }

    #[DataProvider('box')]
    public function test_changing_an_assembly_and_the_box_unticks_itself(bool $silently): void
    {
        $assembly = $this->assemblyMembersKnow();

        $page = Livewire::test(EditAssembly::class, ['record' => $assembly->id])
            ->fillForm(['place' => 'Biblioteca', SilentNotice::FIELD => $silently])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->after(10);
        $this->assertSame($silently ? [] : [AssemblyNoticeKind::Changed], array_slice($this->told(), 1));

        $page->assertSchemaStateSet([SilentNotice::FIELD => false])
            ->fillForm(['place' => 'Casa de cultura'])
            ->call('save');
        $this->after(10);
        $this->assertCount($silently ? 2 : 3, $this->told());
    }

    public function test_marking_a_past_assembly_as_held_tells_nobody(): void
    {
        $assembly = $this->assemblyMembersKnow();
        Carbon::setTestNow($assembly->held_at->addDays(2));

        Livewire::test(EditAssembly::class, ['record' => $assembly->id])
            ->fillForm(['status' => AssemblyStatus::Held->value])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->after(120);

        $this->assertSame(AssemblyStatus::Held, $assembly->refresh()->status);
        $this->assertSame([AssemblyNoticeKind::Called], $this->told());
    }

    /**
     * Saving silently does not stop a notice already waiting (AssemblyNoticesTest), and only that
     * box says so: cancelling, deleting or publishing silently leaves nothing to come out.
     */
    public function test_the_boxes_say_what_they_do_not_stop_and_what_changes_are_told(): void
    {
        foreach ([
            'es' => ['ya hay un aviso esperando', 'enlace para asistir en línea', 'al momento', 'un aviso de esto', 'una hora', 'también si se convocó sin avisar'],
            'en' => ['a notice is already waiting', 'link to attend online', 'at once', 'a notice of this', 'an hour', 'even if it was called without telling them'],
        ] as $locale => [$waiting, $link, $atOnce, $thisOne, $anHour, $calledSilently]) {
            $text = static fn (string $key): string => (string) __('transparency::messages.notices.'.$key, [], $locale);

            $this->assertStringContainsString($waiting, $text('silent.assembly.helper'));
            $this->assertStringContainsString($link, $text('silent.assembly.helper'));
            $this->assertStringContainsString($link, $text('categories.assemblies.description'));

            $this->assertStringContainsString($atOnce, $text('silent.assembly.helper'));
            $this->assertStringContainsString($thisOne, $text('silent.publish.helper'));
            $this->assertStringContainsString($anHour, $text('silent.publish.helper'));

            foreach (['publish', 'cancel', 'delete'] as $box) {
                $this->assertStringNotContainsString($waiting, $text('silent.'.$box.'.helper'));
            }

            foreach (['cancel', 'delete'] as $box) {
                $this->assertStringContainsString($calledSilently, $text('silent.'.$box.'.helper'));
            }
        }
    }

    #[DataProvider('box')]
    public function test_calling_again_from_the_form(bool $silently): void
    {
        $assembly = $this->assemblyMembersKnow();
        $assembly->update(['status' => AssemblyStatus::Cancelled]);
        $this->after(10);

        Livewire::test(EditAssembly::class, ['record' => $assembly->id])
            ->assertFormFieldHidden(SilentNotice::FIELD)
            ->fillForm(['status' => AssemblyStatus::Called->value])
            ->fillForm([SilentNotice::FIELD => $silently])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->after(10);

        $this->assertSame($silently ? [] : [AssemblyNoticeKind::Called], array_slice($this->told(), 2));
    }

    /**
     * The box to say nothing is there as long as cancelling tells somebody: until the last call starts
     */
    public function test_cancelling_silently_is_offered_until_the_last_call_starts(): void
    {
        $assembly = $this->assembly(['second_call_at' => '2027-03-02 18:00:00']);
        $taken = $this->assembly(['second_call_at' => '2027-03-02 18:00:00']);
        $this->after(10);

        // Its second call taken away with the notice still waiting: members still expect it
        Carbon::setTestNow(Carbon::parse('2027-03-01 18:30:00', 'UTC'));
        $taken->update(['second_call_at' => null]);
        Livewire::test(EditAssembly::class, ['record' => $taken->getKey()])
            ->mountAction(AssemblyResource::CANCEL_ACTION)
            ->assertFormFieldVisible(SilentNotice::FIELD);

        foreach (['2027-03-01 18:30:00' => true, '2027-03-02 18:00:00' => false] as $now => $offered) {
            Carbon::setTestNow(Carbon::parse($now, 'UTC'));
            $page = Livewire::test(EditAssembly::class, ['record' => $assembly->getKey()])->mountAction(AssemblyResource::CANCEL_ACTION);
            $offered ? $page->assertFormFieldVisible(SilentNotice::FIELD) : $page->assertFormFieldHidden(SilentNotice::FIELD);
        }
    }

    #[DataProvider('box')]
    public function test_cancelling_an_assembly_from_the_table(bool $silently): void
    {
        $assembly = $this->assemblyMembersKnow();

        Livewire::test(ListAssemblies::class)
            ->callAction(TestAction::make(AssemblyResource::CANCEL_ACTION)->table($assembly), data: ['confirmation' => true, SilentNotice::FIELD => $silently])
            ->assertHasNoActionErrors();
        $this->after(10);

        $this->assertSame($silently ? [] : [AssemblyNoticeKind::Cancelled], array_slice($this->told(), 1));
    }

    #[DataProvider('box')]
    public function test_deleting_an_assembly_still_to_come(bool $silently): void
    {
        $assembly = $this->assemblyMembersKnow();

        Livewire::test(EditAssembly::class, ['record' => $assembly->id])
            ->callAction(DeleteAction::class, data: ['confirmation' => true, SilentNotice::FIELD => $silently])
            ->assertHasNoActionErrors();
        $this->after(10);

        $this->assertDatabaseMissing('transparency_assemblies', ['id' => $assembly->id]);
        $this->assertSame($silently ? [] : [AssemblyNoticeKind::Cancelled], array_slice($this->told(), 1));
    }

    public function test_a_save_and_its_notice_are_kept_together_or_not_at_all(): void
    {
        $assembly = $this->assemblyMembersKnow();
        DB::listen(static function (QueryExecuted $query): void {
            if (str_starts_with($query->sql, 'update "transparency_assembly_notices"')) {
                throw new RuntimeException('the notice could not be kept');
            }
        });

        foreach ([
            fn () => AssemblyResource::saving(false, static fn (): bool => $assembly->update(['place' => 'Biblioteca'])),
            fn () => AssemblyResource::saving(false, static fn (): bool => AssemblyResource::changeStatus($assembly->id, AssemblyStatus::Called, AssemblyStatus::Cancelled)),
            fn () => AssemblyResource::saving(false, static fn (): ?bool => $assembly->delete()),
        ] as $save) {
            try {
                $save();
                $this->fail('An assembly was saved without its notice');
            } catch (RuntimeException $exception) {
                $this->assertSame('the notice could not be kept', $exception->getMessage());
            }
        }

        $this->assertDatabaseHas('transparency_assemblies', ['id' => $assembly->id, 'place' => 'Local social', 'status' => 'called']);
    }

    private function assemblyMembersKnow(): AssemblyModel
    {
        $assembly = $this->assembly();
        $this->after(10);

        return $assembly;
    }

    /**
     * @return list<AssemblyNoticeKind>
     */
    private function told(): array
    {
        return array_map(
            static fn (AssemblyNotification $notice): AssemblyNoticeKind => $notice->kind,
            $this->noticesTo($this->member, AssemblyNotification::class),
        );
    }
}
