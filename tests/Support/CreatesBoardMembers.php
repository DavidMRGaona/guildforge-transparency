<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;

trait CreatesBoardMembers
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function boardMember(string $position, string $displayName, array $attributes = []): BoardMemberModel
    {
        return BoardMemberModel::query()->create(array_merge([
            'position' => $position,
            'display_name' => $displayName,
            'starts_on' => '2024-01-10',
            'ends_on' => null,
            'sort' => 0,
        ], $attributes));
    }
}
