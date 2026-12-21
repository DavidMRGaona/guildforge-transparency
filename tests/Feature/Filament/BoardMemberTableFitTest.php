<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Filament;

use App\Filament\Actions\RowDetailsAction;
use Filament\Actions\ActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Livewire\Livewire;
use Modules\Transparency\Filament\Resources\BoardMemberResource;
use Modules\Transparency\Filament\Resources\BoardMemberResource\Pages\ListBoardMembers;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The board table fits the panel at 375, 768, 1024 and 1280 px with the sidebar open (core#383):
 * row actions in one ⋯ menu headed by «Ver detalles», the main columns wrap and the secondary
 * ones show only from the width where they fit.
 */
final class BoardMemberTableFitTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([BoardMemberResource::class]);
        $this->actingAsPanelAdmin();
    }

    public function test_row_actions_sit_in_a_single_menu_headed_by_the_details(): void
    {
        $actions = $this->table()->getRecordActions();

        $this->assertCount(1, $actions);
        $group = $actions[0];
        $this->assertInstanceOf(ActionGroup::class, $group);
        $this->assertSame([RowDetailsAction::NAME, 'edit', 'delete'], array_keys($group->getFlatActions()));
    }

    public function test_secondary_columns_show_from_the_width_where_they_fit(): void
    {
        $columns = $this->table()->getColumns();

        $this->assertSame(['position', 'display_name', 'starts_on', 'ends_on', 'account'], array_keys($columns));
        $expected = ['position' => null, 'display_name' => null, 'starts_on' => 'sm', 'ends_on' => 'md', 'account' => 'xl'];

        foreach ($expected as $name => $breakpoint) {
            $column = $columns[$name];
            $this->assertInstanceOf(TextColumn::class, $column);
            $this->assertSame($breakpoint, $column->getVisibleFrom(), $name);
        }

        foreach (['position', 'display_name'] as $name) {
            $column = $columns[$name];
            $this->assertInstanceOf(TextColumn::class, $column);
            $this->assertTrue($column->canWrap(), $name);
        }
    }

    private function table(): Table
    {
        $page = Livewire::test(ListBoardMembers::class)->instance();
        $this->assertInstanceOf(ListBoardMembers::class, $page);

        return $page->getTable();
    }
}
