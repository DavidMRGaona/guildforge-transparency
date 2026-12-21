<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\BoardMemberResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Transparency\Filament\Resources\BoardMemberResource;

final class CreateBoardMember extends CreateRecord
{
    protected static string $resource = BoardMemberResource::class;
}
