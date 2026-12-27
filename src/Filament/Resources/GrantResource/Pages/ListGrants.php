<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\GrantResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Schema;
use Modules\Transparency\Filament\Resources\GrantResource;
use Modules\Transparency\Filament\Support\TreasuryGrantActions;

final class ListGrants extends ListRecords
{
    use HasKnowledgeGuideAction;

    protected static string $resource = GrantResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([CreateAction::make(), TreasuryGrantActions::add(), TreasuryGrantActions::refresh(), $this->knowledgeGuideAction('transparency.panel.grants')]);
    }

    public function content(Schema $schema): Schema
    {
        $schema = parent::content($schema);

        return $schema->components([TreasuryGrantActions::unreadWarning(), ...$schema->getComponents(withHidden: true)]);
    }
}
