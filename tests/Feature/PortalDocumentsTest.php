<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Domain\PrivateFiles\PrivateFileKind;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Application\DTOs\DocumentTypeDataDTO;
use Modules\Transparency\Application\Services\DocumentTypeServiceInterface;
use Modules\Transparency\Application\Services\DocumentTypesInterface;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\BuildsDocumentTypes;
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
    use BuildsDocumentTypes;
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

    public function test_the_types_of_the_association_are_groups_in_its_order(): void
    {
        $agreements = $this->ownType('Convenio', 'Convenios', byFiscalYear: true);
        $insurance = $this->ownType('Póliza', 'Seguros <b>del local</b>');
        $this->ownType('Protocolo', 'Protocolos');
        $this->document(['title' => 'Convenio de 2024', 'type' => $agreements, 'fiscal_year' => 2024, 'document_date' => '2026-02-01']);
        $this->document(['title' => 'Convenio de 2025', 'type' => $agreements, 'fiscal_year' => 2025, 'document_date' => '2025-02-01']);
        $this->document(['title' => 'Póliza', 'type' => $insurance]);
        $this->document(['title' => 'Acta de marzo']);
        $types = app(DocumentTypeServiceInterface::class);
        $types->reorder([$insurance, ...array_values(array_diff(array_column(app(DocumentTypesInterface::class)->all(), 'key'), [$insurance]))]);
        $types->update('minutes', DocumentTypeDataDTO::fromInput('Acta general', 'Libro de actas', false));
        // No longer used, its documents are still there
        $types->stopUsing($agreements);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('documents', 3)
                ->where('documents.0.type', $insurance)
                ->where('documents.0.label', 'Seguros <b>del local</b>')
                ->where('documents.1.type', 'minutes')
                ->where('documents.1.label', 'Libro de actas')
                ->where('documents.1.documents.0.approval.status', 'pending')
                ->where('documents.2.type', $agreements)
                ->where('documents.2.byFiscalYear', true)
                ->where('documents.2.documents.0.title', 'Convenio de 2025')
                ->where('documents.2.documents.1.title', 'Convenio de 2024'));
    }

    /** What a type is for is the panel's: the members read the name of its group */
    public function test_what_a_type_is_for_never_reaches_the_members(): void
    {
        $this->document(['type' => $this->ownType('Convenio', 'Convenios', description: 'Frase del panel')]);
        $this->actingAs($this->member());

        foreach (['/transparencia', '/transparencia/documentos'] as $url) {
            $content = (string) $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('Convenios', $content);
            $this->assertStringNotContainsString('Frase del panel', $content);
        }
    }

    public function test_a_document_of_an_unknown_type_is_among_the_other_ones(): void
    {
        $this->document(['title' => 'Otro', 'type' => DocumentType::Other->value, 'document_date' => '2026-01-01']);
        $this->document(['title' => 'Sin tipo', 'type' => 'own_lost', 'document_date' => '2026-02-01']);

        $this->actingAs($this->member())->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('documents', 1)
                ->where('documents.0.label', 'Otros documentos')
                ->where('documents.0.documents.0.title', 'Sin tipo')
                ->where('documents.0.documents.1.title', 'Otro'));
    }
}
