<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\GrantModel;

trait CreatesGrants
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function grant(string $grantor, int $year, int $awardedCents, array $attributes = []): GrantModel
    {
        return GrantModel::query()->create(array_merge([
            'grantor' => $grantor,
            'purpose' => 'Programa de ayudas al asociacionismo',
            'year' => $year,
            'awarded_cents' => $awardedCents,
            'received_cents' => null,
            'resolution_document_id' => null,
        ], $attributes));
    }
}
