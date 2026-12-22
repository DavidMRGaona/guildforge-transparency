<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\AgendaProposalResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Modules\Transparency\Filament\Resources\AgendaProposalResource;

final class ListAgendaProposals extends ListRecords
{
    use HasKnowledgeGuideAction;

    protected static string $resource = AgendaProposalResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([$this->knowledgeGuideAction('transparency.panel.proposals')]);
    }
}
