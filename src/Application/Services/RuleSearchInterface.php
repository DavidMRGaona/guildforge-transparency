<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Application\DTOs\RuleSearchResultDTO;

/**
 * The search of the portal: the site's search limited to the articles of the statutes and the
 * internal rules, for the person searching. Never throws: a search that fails answers a marked,
 * empty result.
 */
interface RuleSearchInterface
{
    public const int MIN_LENGTH = 2;

    public const int MAX_LENGTH = 200;

    /** Articles listed at most; a search that matches more says so */
    public const int LIMIT = 20;

    public function search(string $query, ?object $user): RuleSearchResultDTO;
}
