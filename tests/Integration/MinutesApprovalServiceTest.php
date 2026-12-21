<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use Illuminate\Support\Carbon;
use Modules\Transparency\Application\DTOs\DocumentDataDTO;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentRefusal;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\MinutesApproval;
use Modules\Transparency\Domain\Exceptions\DocumentNotFoundException;
use Modules\Transparency\Domain\Exceptions\DocumentRefusedException;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\PrivateFiles\PrivateFileFixtures;

/**
 * Minutes are pending until the board approves them: then they carry the day and, optionally, the
 * assembly that approved them, and their file can no longer change. Withdrawing the approval takes
 * them back to pending. Pending minutes can be replaced by a corrected file, without keeping the old.
 */
final class MinutesApprovalServiceTest extends ModuleTestCase
{
    use CreatesAssemblies;
    use CreatesTransparencyDocuments;
    use PrivateFileFixtures;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-04-10 12:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        $this->removePrivateFileFixtures();

        parent::tearDown();
    }

    public function test_minutes_start_pending_and_other_documents_have_no_approval(): void
    {
        $this->assertSame(MinutesApproval::Pending, $this->document()->approval());
        $this->assertNull($this->document(['type' => DocumentType::Notices->value])->approval());
    }

    public function test_approving_keeps_the_day_and_the_assembly_that_approved_them(): void
    {
        $minutes = $this->document();
        $assembly = $this->assembly(['held_at' => '2027-04-01 17:00:00', 'status' => AssemblyStatus::Held->value]);

        $this->service()->approve($minutes->id, '2027-04-01', $assembly->id);

        $minutes->refresh();
        $this->assertSame(MinutesApproval::Approved, $minutes->approval());
        $this->assertSame('2027-04-01', $minutes->approved_on?->format('Y-m-d'));
        $this->assertSame($assembly->id, $minutes->approving_assembly_id);
    }

    public function test_approving_needs_no_assembly(): void
    {
        $minutes = $this->document();

        $this->service()->approve($minutes->id, '2027-04-10', null);

        $minutes->refresh();
        $this->assertSame(MinutesApproval::Approved, $minutes->approval());
        $this->assertNull($minutes->approving_assembly_id);
    }

    /**
     * @return array<string, array{string, string|null, DocumentRefusal}>
     */
    public static function refusedApprovals(): array
    {
        return [
            'a day that does not exist' => ['2027-02-30', null, DocumentRefusal::InvalidApprovalDate],
            'not a day' => ['mañana', null, DocumentRefusal::InvalidApprovalDate],
            // 2027-04-11 in Madrid is still the future at 14:00 of the 10th there
            'a day still to come' => ['2027-04-11', null, DocumentRefusal::InvalidApprovalDate],
            'an assembly nobody holds' => ['2027-04-01', '00000000-0000-4000-8000-000000000000', DocumentRefusal::AssemblyNotFound],
            'a malformed assembly' => ['2027-04-01', 'not-a-uuid', DocumentRefusal::AssemblyNotFound],
        ];
    }

    #[DataProvider('refusedApprovals')]
    public function test_an_impossible_approval_is_refused(string $day, ?string $assembly, DocumentRefusal $reason): void
    {
        $minutes = $this->document();

        $this->assertRefused($reason, fn () => $this->service()->approve($minutes->id, $day, $assembly));
        $this->assertSame(MinutesApproval::Pending, $minutes->refresh()->approval());
    }

    public function test_a_cancelled_assembly_approves_nothing(): void
    {
        $minutes = $this->document();
        $cancelled = $this->assembly(['status' => AssemblyStatus::Cancelled->value]);

        $this->assertRefused(DocumentRefusal::AssemblyNotFound, fn () => $this->service()->approve($minutes->id, '2027-04-01', $cancelled->id));
    }

    public function test_only_minutes_are_approved_and_only_once(): void
    {
        $notice = $this->document(['type' => DocumentType::Notices->value]);
        $this->assertRefused(DocumentRefusal::NotMinutes, fn () => $this->service()->approve($notice->id, '2027-04-01', null));

        $minutes = $this->document();
        $this->service()->approve($minutes->id, '2027-04-01', null);
        $this->assertRefused(DocumentRefusal::AlreadyApproved, fn () => $this->service()->approve($minutes->id, '2027-04-02', null));
        $this->assertSame('2027-04-01', $minutes->refresh()->approved_on?->format('Y-m-d'));
    }

    public function test_withdrawing_takes_them_back_to_pending(): void
    {
        $minutes = $this->document();
        $this->service()->approve($minutes->id, '2027-04-01', $this->assembly()->id);

        $this->service()->withdrawApproval($minutes->id);

        $minutes->refresh();
        $this->assertSame(MinutesApproval::Pending, $minutes->approval());
        $this->assertNull($minutes->approved_on);
        $this->assertNull($minutes->approving_assembly_id);
        $this->assertRefused(DocumentRefusal::NotApproved, fn () => $this->service()->withdrawApproval($minutes->id));
    }

    public function test_approving_or_withdrawing_a_document_that_is_gone_says_so(): void
    {
        foreach (['00000000-0000-4000-8000-000000000000', 'not-a-uuid'] as $id) {
            try {
                $this->service()->approve($id, '2027-04-01', null);
                $this->fail('A missing document was approved');
            } catch (DocumentNotFoundException) {
                $this->addToAssertionCount(1);
            }

            try {
                $this->service()->withdrawApproval($id);
                $this->fail('A missing document lost an approval');
            } catch (DocumentNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_pending_minutes_take_a_corrected_file_and_the_previous_one_goes(): void
    {
        $minutes = $this->document();
        $previous = $minutes->file_path;

        $this->service()->update($minutes->id, $this->data(), $this->pdfFixture());

        $minutes->refresh();
        $this->assertNotSame($previous, $minutes->file_path);
        $this->assertSame([$previous], $this->privateStore()->released);
    }

    public function test_approved_minutes_refuse_a_new_file_and_store_nothing(): void
    {
        $minutes = $this->document();
        $this->service()->approve($minutes->id, '2027-04-01', null);
        $path = $minutes->refresh()->file_path;

        $this->assertRefused(DocumentRefusal::ApprovedFileLocked, fn () => $this->service()->update($minutes->id, $this->data(), $this->pdfFixture()));

        $this->assertSame($path, $minutes->refresh()->file_path);
        $this->assertSame([$path], array_keys($this->privateStore()->files));
        $this->assertSame([], $this->privateStore()->released);
    }

    public function test_approved_minutes_stay_minutes_but_the_rest_can_be_edited(): void
    {
        $minutes = $this->document();
        $this->service()->approve($minutes->id, '2027-04-01', null);

        $this->assertRefused(DocumentRefusal::ApprovedTypeLocked, fn () => $this->service()->update($minutes->id, $this->data(DocumentType::Other)));

        $this->service()->update($minutes->id, $this->data(status: DocumentStatus::Draft));
        $minutes->refresh();
        $this->assertSame(DocumentType::Minutes, $minutes->type);
        $this->assertSame(DocumentStatus::Draft, $minutes->status);
        $this->assertSame(MinutesApproval::Approved, $minutes->approval());
    }

    public function test_minutes_keep_the_assembly_they_belong_to_and_other_documents_never_do(): void
    {
        $assembly = $this->assembly();
        $minutes = $this->document();

        $this->service()->update($minutes->id, $this->data(assemblyId: strtoupper($assembly->id)));
        $this->assertSame($assembly->id, $minutes->refresh()->assembly_id);

        $this->service()->update($minutes->id, $this->data(DocumentType::Other, assemblyId: $assembly->id));
        $this->assertNull($minutes->refresh()->assembly_id);

        $this->assertRefused(
            DocumentRefusal::AssemblyNotFound,
            fn () => $this->service()->update($minutes->id, $this->data(assemblyId: '00000000-0000-4000-8000-000000000000')),
        );
    }

    /**
     * Deleting an assembly unlinks the minutes, which keep their approval and its day.
     */
    public function test_deleting_an_assembly_keeps_the_approval_and_its_day(): void
    {
        $assembly = $this->assembly();
        $minutes = $this->document();
        $this->service()->update($minutes->id, $this->data(assemblyId: $assembly->id));
        $this->service()->approve($minutes->id, '2027-04-01', $assembly->id);

        $assembly->delete();

        $minutes->refresh();
        $this->assertNull($minutes->assembly_id);
        $this->assertNull($minutes->approving_assembly_id);
        $this->assertSame(MinutesApproval::Approved, $minutes->approval());
        $this->assertSame('2027-04-01', $minutes->approved_on?->format('Y-m-d'));
    }

    private function assertRefused(DocumentRefusal $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('Expected a refusal: '.$reason->value);
        } catch (DocumentRefusedException $exception) {
            $this->assertSame($reason, $exception->reason);
        }
    }

    private function service(): DocumentServiceInterface
    {
        return app(DocumentServiceInterface::class);
    }

    private function data(DocumentType $type = DocumentType::Minutes, DocumentStatus $status = DocumentStatus::Published, ?string $assemblyId = null): DocumentDataDTO
    {
        return DocumentDataDTO::fromInput('Acta de la asamblea', $type, '2027-03-15', null, null, $status, 2027, $assemblyId);
    }
}
