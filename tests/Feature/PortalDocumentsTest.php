<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Domain\PrivateFiles\PrivateFileKind;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The documents block of `/transparencia`: published documents grouped by kind in a fixed order,
 * newest first (accounts, budgets and activity reports by fiscal year); empty kinds left out; drafts
 * never listed; nothing about where the file is kept.
 */
final class PortalDocumentsTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesTransparencyDocuments;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    public function test_published_documents_are_grouped_by_kind_newest_first(): void
    {
        $this->document(['title' => 'Acta de enero', 'document_date' => '2026-01-20']);
        $this->document(['title' => 'Acta de marzo', 'document_date' => '2026-03-15']);
        $this->document(['title' => 'Cuentas 2024', 'type' => DocumentType::AnnualAccounts->value, 'fiscal_year' => 2024, 'document_date' => '2026-02-01']);
        $this->document(['title' => 'Cuentas 2025', 'type' => DocumentType::AnnualAccounts->value, 'fiscal_year' => 2025, 'document_date' => '2025-12-30']);
        $this->document(['title' => 'Cuentas 2025 corregidas', 'type' => DocumentType::AnnualAccounts->value, 'fiscal_year' => 2025, 'document_date' => '2026-01-05']);
        $this->document(['title' => 'Logo en alta resolución', 'type' => DocumentType::Other->value, 'document_date' => '2025-06-01', 'description' => 'Para carteles.'], PrivateFileKind::Csv, "a;b\n");
        $this->document(['title' => 'Presupuesto en borrador', 'type' => DocumentType::Budget->value, 'fiscal_year' => 2026, 'status' => DocumentStatus::Draft->value]);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Transparency/Index', false)
                ->has('documents', 3)
                ->where('documents.0.type', 'minutes')
                ->where('documents.0.label', 'Actas de asamblea')
                ->where('documents.0.byFiscalYear', false)
                ->where('documents.0.documents.0.title', 'Acta de marzo')
                ->where('documents.0.documents.1.title', 'Acta de enero')
                ->where('documents.1.type', 'annual_accounts')
                ->where('documents.1.byFiscalYear', true)
                ->where('documents.1.documents.0.title', 'Cuentas 2025 corregidas')
                ->where('documents.1.documents.1.title', 'Cuentas 2025')
                ->where('documents.1.documents.2.title', 'Cuentas 2024')
                ->where('documents.2.type', 'other')
                ->where('documents.2.label', 'Otros documentos'));
    }

    public function test_each_document_says_what_members_need_and_nothing_about_the_store(): void
    {
        $document = $this->document([
            'title' => 'Logo en alta resolución',
            'type' => DocumentType::Other->value,
            'document_date' => '2025-06-01',
            'description' => 'Para carteles.',
        ], PrivateFileKind::Csv, "a;b\n");

        $response = $this->actingAs($this->member())->get('/transparencia');

        $response->assertInertia(fn (Assert $page): Assert => $page
            ->where('documents.0.documents.0', [
                'id' => $document->id,
                'title' => 'Logo en alta resolución',
                'date' => '2025-06-01',
                'fiscalYear' => null,
                'description' => 'Para carteles.',
                'kind' => 'CSV',
                'bytes' => 4,
                'url' => '/transparencia/documentos/'.$document->id,
                'approval' => null,
            ]));
        $this->assertStringNotContainsString($document->file_path, (string) $response->getContent());
    }

    public function test_no_published_documents_means_no_groups(): void
    {
        $this->document(['status' => DocumentStatus::Draft->value]);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('documents', []));
    }
}
