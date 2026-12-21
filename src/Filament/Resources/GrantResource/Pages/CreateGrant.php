<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\GrantResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Transparency\Filament\Resources\GrantResource;

final class CreateGrant extends CreateRecord
{
    protected static string $resource = GrantResource::class;
}
