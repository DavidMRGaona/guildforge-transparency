<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Members read minutes before the assembly approves them: each published one says whether it is
 * still pending or when it was approved. Other documents carry no approval at all.
 */
final class MinutesApprovalPortalTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesAssemblies;
    use CreatesTransparencyDocuments;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    public function test_each_minutes_says_whether_it_is_pending_or_when_it_was_approved(): void
    {
        $this->document(['title' => 'Acta pendiente', 'document_date' => '2027-03-01']);
        $this->document(['title' => 'Acta aprobada', 'document_date' => '2026-03-01', 'approved_on' => '2027-03-01']);
        $this->document(['title' => 'Convocatoria', 'type' => DocumentType::Notices->value]);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('documents.0.type', DocumentType::Minutes->value)
                ->where('documents.0.documents.0.title', 'Acta pendiente')
                ->where('documents.0.documents.0.approval', ['status' => 'pending', 'approvedOn' => null])
                ->where('documents.0.documents.1.title', 'Acta aprobada')
                ->where('documents.0.documents.1.approval', ['status' => 'approved', 'approvedOn' => '2027-03-01'])
                ->where('documents.1.documents.0.approval', null));
    }

    public function test_draft_minutes_stay_out_whatever_their_approval(): void
    {
        $this->document(['status' => DocumentStatus::Draft->value, 'approved_on' => '2027-03-01']);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('documents', []));
    }

    public function test_an_approval_survives_the_deletion_of_its_assembly(): void
    {
        $assembly = $this->assembly();
        $this->document(['approved_on' => '2027-03-01', 'assembly_id' => $assembly->id, 'approving_assembly_id' => $assembly->id]);

        $assembly->delete();

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('documents.0.documents.0.approval', ['status' => 'approved', 'approvedOn' => '2027-03-01']));
    }
}
