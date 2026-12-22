<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Filament\Actions\RowDetailsAction;
use Filament\Actions\ActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Livewire\Livewire;
use Modules\Transparency\Filament\Resources\AssemblyResource;
use Modules\Transparency\Filament\Resources\AssemblyResource\Pages\ListAssemblies;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The assemblies table fits the panel at 375, 768, 1024 and 1280 px with the sidebar open
 * (core#383): row actions in one ⋯ menu headed by «Ver detalles», the date and the status always
 * in view, the rest only from the width where it fits.
 */
final class AssemblyTableFitTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([AssemblyResource::class, TransparencyDocumentResource::class]);
        $this->actingAsPanelAdmin();
    }

    public function test_row_actions_sit_in_a_single_menu_headed_by_the_details(): void
    {
        $actions = $this->table()->getRecordActions();

        $this->assertCount(1, $actions);
        $group = $actions[0];
        $this->assertInstanceOf(ActionGroup::class, $group);
        $this->assertSame([RowDetailsAction::NAME, 'edit', AssemblyResource::ADD_MINUTES_ACTION, AssemblyResource::CANCEL_ACTION, 'delete'], array_keys($group->getFlatActions()));
    }

    public function test_secondary_columns_show_from_the_width_where_they_fit(): void
    {
        $columns = $this->table()->getColumns();

        $this->assertSame(['held_at', 'second_call_at', 'status', 'kind', 'place', 'notice'], array_keys($columns));
        $expected = ['held_at' => null, 'second_call_at' => '2xl', 'status' => null, 'kind' => 'sm', 'place' => 'md', 'notice' => 'xl'];

        foreach ($expected as $name => $breakpoint) {
            $column = $columns[$name];
            $this->assertInstanceOf(TextColumn::class, $column);
            $this->assertSame($breakpoint, $column->getVisibleFrom(), $name);
        }

        $place = $columns['place'];
        $this->assertInstanceOf(TextColumn::class, $place);
        $this->assertTrue($place->canWrap());
    }

    private function table(): Table
    {
        $page = Livewire::test(ListAssemblies::class)->instance();
        $this->assertInstanceOf(ListAssemblies::class, $page);

        return $page->getTable();
    }
}
