<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\RuleVersionResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Transparency\Filament\Resources\RuleVersionResource;

final class ListRuleVersions extends ListRecords
{
    use HasKnowledgeGuideAction;

    protected static string $resource = RuleVersionResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([CreateAction::make(), $this->knowledgeGuideAction('transparency.panel.rules')]);
    }
}
