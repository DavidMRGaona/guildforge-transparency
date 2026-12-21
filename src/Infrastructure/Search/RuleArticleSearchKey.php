<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Search;

use App\Application\Search\DTOs\SearchDocumentDTO;
use Illuminate\Support\Str;

/**
 * The search document id of one article: its version and its anchor («<version id>:articulo-12»).
 * Article rows are written again whenever a version's text changes, so their own ids are never
 * used; the anchor is what stays. An anchor too long for the stored id (or one that could be
 * mistaken for a hashed one) is replaced by a hash of it, marked with «~», which slugs never hold.
 */
final class RuleArticleSearchKey
{
    private const string SEPARATOR = ':';

    private const string HASHED = '~';

    /** Room left for the anchor after the version id (36) and the separator */
    private const int MAX_ANCHOR_LENGTH = SearchDocumentDTO::MAX_ID_LENGTH - 37;

    public static function of(string $versionId, string $anchor): string
    {
        $part = strlen($anchor) <= self::MAX_ANCHOR_LENGTH && ! str_starts_with($anchor, self::HASHED) && ! str_contains($anchor, self::SEPARATOR)
            ? $anchor
            : self::HASHED.substr(hash('sha256', $anchor), 0, 40);

        return strtolower($versionId).self::SEPARATOR.$part;
    }

    /**
     * The version a key names, or null when the key is not one of this source's.
     */
    public static function versionOf(string $key): ?string
    {
        $versionId = strstr($key, self::SEPARATOR, true);

        return $versionId !== false && Str::isUuid($versionId) && strlen($key) > strlen($versionId) + 1
            ? strtolower($versionId)
            : null;
    }

    /**
     * The anchor a key holds as it is, or null when it holds a hash (or is not a key at all).
     */
    public static function plainAnchorOf(string $key): ?string
    {
        if (self::versionOf($key) === null) {
            return null;
        }

        $part = substr($key, 37);

        return str_starts_with($part, self::HASHED) ? null : $part;
    }
}
