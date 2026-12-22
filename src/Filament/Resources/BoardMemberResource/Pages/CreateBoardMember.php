<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\BoardMemberResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Modules\Transparency\Filament\Resources\BoardMemberResource;

final class CreateBoardMember extends CreateRecord
{
    use HasKnowledgeGuideAction;

    protected static string $resource = BoardMemberResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([$this->knowledgeGuideAction('transparency.panel.board')]);
    }
}
