<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\AgendaProposalResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Transparency\Filament\Resources\AgendaProposalResource;

final class ListAgendaProposals extends ListRecords
{
    protected static string $resource = AgendaProposalResource::class;
}
