<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Resources\DocumentRequestResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Transparency\Filament\Resources\DocumentRequestResource;

final class ListDocumentRequests extends ListRecords
{
    protected static string $resource = DocumentRequestResource::class;
}
