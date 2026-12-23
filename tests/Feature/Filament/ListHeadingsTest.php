<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use Livewire\Livewire;
use Modules\Transparency\Filament\Resources\AssemblyResource;
use Modules\Transparency\Filament\Resources\BoardMemberResource;
use Modules\Transparency\Filament\Resources\BoardMemberResource\Pages\ListBoardMembers;
use Modules\Transparency\Filament\Resources\DocumentRequestResource;
use Modules\Transparency\Filament\Resources\DocumentTypeResource;
use Modules\Transparency\Filament\Resources\GrantResource;
use Modules\Transparency\Filament\Resources\RuleVersionResource;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\ListTransparencyDocuments;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The labels of the resources are written in lower case, for the sentences of the panel («Crear
 * asamblea»); as the heading and the breadcrumb of a list they start with a capital. Column headings
 * are short, so the tables fit on phones and beside the open sidebar.
 */
final class ListHeadingsTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    /**
     * @return iterable<string, array{class-string<\Filament\Resources\Resource>, string}>
     */
    public static function resources(): iterable
    {
        yield 'documents' => [TransparencyDocumentResource::class, 'Documentos de transparencia'];
        yield 'types' => [DocumentTypeResource::class, 'Tipos de documento del portal'];
        yield 'rules' => [RuleVersionResource::class, 'Versiones de las normas'];
        yield 'board' => [BoardMemberResource::class, 'Cargos de la junta'];
        yield 'assemblies' => [AssemblyResource::class, 'Asambleas'];
        yield 'grants' => [GrantResource::class, 'Subvenciones'];
        yield 'requests' => [DocumentRequestResource::class, 'Solicitudes a la junta'];
    }

    /**
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    #[DataProvider('resources')]
    public function test_the_heading_and_the_breadcrumb_start_with_a_capital(string $resource, string $heading): void
    {
        $this->assertSame($heading, $resource::getTitleCasePluralModelLabel());
        $this->assertSame($heading, $resource::getBreadcrumb());
        // In sentences it stays as it was
        $this->assertSame(mb_strtolower($heading), $resource::getPluralModelLabel());
    }

    public function test_long_field_names_are_short_as_column_headings(): void
    {
        $this->registerOnAdminPanel([TransparencyDocumentResource::class, DocumentTypeResource::class, BoardMemberResource::class]);
        $this->actingAsPanelAdmin();

        $documents = Livewire::test(ListTransparencyDocuments::class)->instance();
        $board = Livewire::test(ListBoardMembers::class)->instance();
        $this->assertInstanceOf(ListTransparencyDocuments::class, $documents);
        $this->assertInstanceOf(ListBoardMembers::class, $board);

        $this->assertSame('Fecha', $documents->getTable()->getColumn('document_date')?->getLabel());
        $this->assertSame('Nombre', $board->getTable()->getColumn('display_name')?->getLabel());
    }
}
