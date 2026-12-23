<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Search;

use App\Application\Search\DTOs\SiteSearchHitDTO;
use App\Application\Search\DTOs\SiteSearchQueryDTO;
use App\Application\Search\Services\SearchAudienceResolverInterface;
use App\Application\Search\Services\SearchSourceRegistryInterface;
use App\Application\Search\Services\SiteSearchInterface;
use Illuminate\Support\Facades\Log;
use Modules\Transparency\Application\DTOs\RuleSearchHitDTO;
use Modules\Transparency\Application\DTOs\RuleSearchResultDTO;
use Modules\Transparency\Application\Services\RuleSearchInterface;
use Throwable;

/**
 * Asks the site's search for this module's type alone, with the person's audiences: members find
 * every article and the rest those of public rules, and the source checks each hit again when it is
 * read. The core's search falls back to the database when Meilisearch fails;
 * anything else that fails is logged by class and answered as a failed search.
 */
final readonly class SiteRuleSearch implements RuleSearchInterface
{
    public function __construct(
        private SiteSearchInterface $engine,
        private SearchAudienceResolverInterface $audiences,
        private SearchSourceRegistryInterface $sources,
    ) {}

    public function search(string $query, ?object $user): RuleSearchResultDTO
    {
        try {
            // A source the registry left out (another module took the type) is not this module's
            if (! $this->isRegistered()) {
                Log::warning('Search in the rules failed: its search source is not registered');

                return RuleSearchResultDTO::failed();
            }

            $result = $this->engine->search(new SiteSearchQueryDTO(
                query: $query,
                audiences: $this->audiences->for($user),
                types: [RuleArticleSearchSource::TYPE],
                type: RuleArticleSearchSource::TYPE,
                offset: 0,
                limit: self::LIMIT,
                user: $user,
                includeHelp: false,
            ));
        } catch (Throwable $exception) {
            // Never what was searched for
            Log::warning('Search in the rules failed', ['exception' => $exception::class]);

            return RuleSearchResultDTO::failed();
        }

        $hits = array_values(array_map(
            static fn (SiteSearchHitDTO $hit): RuleSearchHitDTO => new RuleSearchHitDTO($hit->title, $hit->url, $hit->meta, $hit->snippet),
            array_filter($result->hits, static fn (SiteSearchHitDTO $hit): bool => $hit->type === RuleArticleSearchSource::TYPE),
        ));

        // The engine counts what it has stored. Only a full page says there is more: a shorter one lost
        // rows the person does not read, and the count would tell of them
        return new RuleSearchResultDTO($hits, more: $result->total > self::LIMIT && count($hits) === self::LIMIT, failed: false);
    }

    private function isRegistered(): bool
    {
        return array_any($this->sources->indexedSources(), fn ($source) => $source instanceof RuleArticleSearchSource);
    }
}
