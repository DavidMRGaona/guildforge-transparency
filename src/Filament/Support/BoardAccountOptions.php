<?php

declare(strict_types=1);

namespace Modules\Transparency\Filament\Support;

use App\Domain\Profiles\PublicName;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The accounts a board entry may be linked to, found and shown by their public name only: never by
 * email or account name. Bots (left out by the core's global scope), deactivated and anonymized
 * accounts, and accounts without a public name are never offered.
 */
final class BoardAccountOptions
{
    public const int LIMIT = 50;

    /**
     * @return array<string, string> account id => public name
     */
    public function search(string $term): array
    {
        $needle = mb_strtolower(trim($term));

        if ($needle === '') {
            return [];
        }

        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $needle);

        return $this->offered()
            ->whereRaw("lower(display_name) like ? escape '\\'", ['%'.$escaped.'%'])
            ->orderBy('display_name')
            ->limit(self::LIMIT)
            ->pluck('display_name', 'id')
            ->all();
    }

    /**
     * The public name of an offered account; null for any other.
     */
    public function label(mixed $id): ?string
    {
        if (! is_string($id) || ! Str::isUuid($id)) {
            return null;
        }

        $name = $this->offered()->whereKey(Str::lower($id))->value('display_name');

        return is_string($name) ? $name : null;
    }

    public function isOffered(mixed $id): bool
    {
        return $this->label($id) !== null;
    }

    /**
     * @return Builder<UserModel>
     */
    private function offered(): Builder
    {
        return UserModel::query()
            ->whereNull('anonymized_at')
            // PublicName::isMissing(), null included
            ->whereRaw('trim(display_name, ?) <> ?', [PublicName::BLANK_CHARACTERS, '']);
    }
}
