<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;

trait CreatesAssemblies
{
    /**
     * @param  array<string, mixed>  $attributes  `held_at` is an instant in the storage zone
     */
    protected function assembly(array $attributes = []): AssemblyModel
    {
        return AssemblyModel::query()->create(array_merge([
            'kind' => AssemblyKind::Ordinary->value,
            'held_at' => '2027-03-01 18:00:00',
            'place' => 'Local social',
            'online_url' => null,
            'agenda' => ['Lectura y aprobación del acta anterior', 'Cuentas del ejercicio'],
            'notice_document_id' => null,
            'status' => AssemblyStatus::Called->value,
        ], $attributes));
    }
}
