<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Search\DTOs\SiteSearchQueryDTO;
use App\Application\Search\DTOs\SiteSearchResultDTO;
use App\Application\Search\Services\SearchIndexerInterface;
use App\Application\Search\Services\SearchSourceRegistryInterface;
use App\Application\Search\Services\SiteSearchInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Http\Middleware\KeepOutOfSearchEngines;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Infrastructure\Search\Index\NullSearchIndexWriter;
use App\Infrastructure\Search\Index\SearchIndexWriterInterface;
use App\Infrastructure\Search\Search\DatabaseSiteSearch;
use App\Infrastructure\Search\Search\FallbackSiteSearch;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Mockery\MockInterface;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Infrastructure\Search\RuleArticleSearchSource;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\LooksAsReaders;
use Modules\Transparency\Tests\Support\RecordingSearchIndexer;
use Modules\Transparency\TransparencyServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The search box of the portal and of the rules' pages finds the articles of the statutes and the
 * internal rules in force and proposed, for association members only, through the site's search
 * (the database when Meilisearch fails). Members also find them in `/buscar`, in a tab of their own.
 */
final class RuleSearchTest extends ModuleTestCase
{
    use CreatesRuleVersions;
    use LooksAsReaders;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private const string STATUTES = "Artículo 1. Nombre.\nSe llama Ejemplo.\nArtículo 2. Cuotas.\nLas cuotas se pagan cada año en enero.";

    private const string URL = '/transparencia/normas/buscar';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(new DateTimeImmutable('2027-03-10 12:00:00'));
        // The stored documents, searched by the database engine
        $this->app->instance(SearchIndexWriterInterface::class, new NullSearchIndexWriter);
    }

    public function test_a_member_finds_the_article_that_speaks_of_it(): void
    {
        $inForce = $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES, 'Estatutos de 2026');
        $proposal = $this->proposed(RuleKind::Statutes, '2027-04-20', "Artículo 2. Cuotas.\nLas cuotas se pagan cada trimestre.");
        $this->draft(RuleKind::InternalRules, text: "Artículo 1. Cuotas.\nBorrador secreto de cuotas.");
        $this->repealed(RuleKind::InternalRules, '2020-01-10', '2021-01-10', "Artículo 1. Cuotas.\nCuotas derogadas.");

        $response = $this->actingAs($this->member())->getJson(self::URL.'?q=cuotas');

        $response->assertOk();
        $response->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->assertJsonPath('failed', false);
        $response->assertJsonPath('more', false);
        $response->assertJsonCount(2, 'hits');

        $urls = array_column((array) $response->json('hits'), 'url');
        sort($urls);
        $this->assertSame([
            '/transparencia/estatutos#articulo-2',
            '/transparencia/estatutos?version='.$proposal.'#articulo-2',
        ], $urls);

        $hit = collect((array) $response->json('hits'))->firstWhere('url', '/transparencia/estatutos#articulo-2');
        $this->assertIsArray($hit);
        $this->assertSame('Estatutos · Artículo 2. Cuotas', $hit['title']);
        $this->assertSame('Estatutos de 2026', $hit['meta']);
        $this->assertContains(['text' => 'cuotas', 'match' => true], array_map(
            static fn (array $segment): array => ['text' => mb_strtolower($segment['text']), 'match' => $segment['match']],
            $hit['snippet'],
        ));
        $this->assertNotSame('', $inForce);
    }

    public function test_the_portal_and_the_rules_pages_offer_the_search(): void
    {
        $member = $this->member();

        $this->actingAs($member)->get('/transparencia')
            ->assertInertia(fn (Assert $page): Assert => $page->where('rulesSearchUrl', self::URL));
        $this->actingAs($member)->get('/transparencia/normas-de-regimen-interno')
            ->assertInertia(fn (Assert $page): Assert => $page->where('searchUrl', self::URL));
    }

    public function test_only_members_search_the_rules(): void
    {
        $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES);

        $this->getJson(self::URL.'?q=cuotas')->assertUnauthorized();

        $this->actingAs(UserModel::factory()->create())->getJson(self::URL.'?q=cuotas')
            ->assertForbidden()
            ->assertJson(['error' => 'members_only'])
            ->assertJsonMissingPath('hits');
    }

    public function test_a_member_who_must_verify_the_email_finds_nothing(): void
    {
        $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES);
        $settings = app(SettingsServiceInterface::class);
        $settings->set('auth_email_verification_required', '1');
        // Fixed here, not left to the migration: it stamps the time it ran
        $settings->set('email_verification_enforced_since', '2026-01-01T00:00:00+00:00');
        $member = $this->member(['email_verified_at' => null, 'created_at' => '2026-06-01 10:00:00']);

        $this->actingAs($member)->getJson(self::URL.'?q=cuotas')
            ->assertForbidden()
            ->assertJsonMissingPath('hits');

        // Its search is a guest's, whatever its role
        $this->actingAs($member)->get('/buscar?q=cuotas')
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('tabs', static fn (Collection $tabs): bool => ! $tabs->contains('key', RuleArticleSearchSource::TYPE))
                ->where('results', static fn (Collection $results): bool => ! $results->contains('type', RuleArticleSearchSource::TYPE)));
    }

    /**
     * With the statutes public, everybody finds their articles in force and nothing of the proposal
     * nor of the internal rules, in the portal's box and in the site's search alike.
     */
    #[DataProvider('outsiders')]
    public function test_everybody_finds_the_articles_of_public_rules_and_no_other(string $who): void
    {
        $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES);
        $this->proposed(RuleKind::Statutes, '2027-04-20', "Artículo 2. Cuotas.\nLas cuotas se pagan cada trimestre.");
        $this->inForce(RuleKind::InternalRules, '2026-05-01', "Artículo 7. Cuotas.\nLas cuotas atrasadas.");
        $this->publish(PortalBlock::Statutes);
        $this->lookAs($who);

        $response = $this->getJson(self::URL.'?q=cuotas')->assertOk();
        $this->assertSame(['/transparencia/estatutos#articulo-2'], array_column((array) $response->json('hits'), 'url'));
        $response->assertJsonPath('more', false);
        $response->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);

        $this->get('/buscar?q=cuotas')->assertInertia(fn (Assert $page): Assert => $page
            ->where('tabs', static fn (Collection $tabs): bool => $tabs->firstWhere('key', RuleArticleSearchSource::TYPE)['count'] === 1)
            ->where('results', static fn (Collection $results): bool => $results->where('type', RuleArticleSearchSource::TYPE)->pluck('url')->all() === ['/transparencia/estatutos#articulo-2']));

        // Back to the members: gone at once, and the box asks for a member again
        $this->publish();
        $this->assertNothingFound();
        $refused = $this->getJson(self::URL.'?q=cuotas')->assertJsonMissingPath('hits');
        $who === 'visitor' ? $refused->assertUnauthorized() : $refused->assertForbidden();
    }

    /**
     * The settings are the members' again and the documents could not be stored again yet: they
     * still say anybody finds them, and nobody but a member does.
     */
    public function test_an_index_that_lags_behind_shows_nothing_of_rules_no_longer_public(): void
    {
        $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES);
        $this->inForce(RuleKind::InternalRules, '2026-05-01', "Artículo 7. Cuotas.\nLas cuotas atrasadas.");
        $this->publish(PortalBlock::Statutes, PortalBlock::InternalRules);
        $this->getJson(self::URL.'?q=cuotas')->assertJsonCount(2, 'hits');

        $this->app->instance(SearchIndexerInterface::class, new RecordingSearchIndexer);
        $this->publish(PortalBlock::Statutes);

        $answer = $this->getJson(self::URL.'?q=cuotas')->assertOk();
        $this->assertSame(['/transparencia/estatutos#articulo-2'], array_column((array) $answer->json('hits'), 'url'));

        $this->publish();
        $this->assertNothingFound();
    }

    public function test_a_shorter_page_never_says_there_is_more(): void
    {
        $many = implode("\n", array_map(static fn (int $number): string => "Artículo {$number}. Cuotas.\nLas cuotas.", range(1, 30)));
        $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES);
        $this->inForce(RuleKind::InternalRules, '2026-05-01', $many);
        $this->publish(PortalBlock::Statutes, PortalBlock::InternalRules);
        $this->getJson(self::URL.'?q=cuotas')->assertJsonPath('more', true);

        $this->app->instance(SearchIndexerInterface::class, new RecordingSearchIndexer);
        $this->publish(PortalBlock::Statutes);

        $this->getJson(self::URL.'?q=cuotas')->assertOk()->assertJsonPath('more', false);
    }

    public function test_visitors_have_a_limit_of_their_own(): void
    {
        $this->publish(PortalBlock::Statutes);

        for ($attempt = 0; $attempt < TransparencyServiceProvider::VISITOR_RULES_SEARCHES_PER_MINUTE; $attempt++) {
            $this->getJson(self::URL.'?q=cuotas')->assertOk();
        }

        $this->getJson(self::URL.'?q=cuotas')->assertTooManyRequests()->assertHeader('X-Robots-Tag', KeepOutOfSearchEngines::VALUE);
        // From another address, and signed in from the same one
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->getJson(self::URL.'?q=cuotas')->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->actingAs(UserModel::factory()->create())->getJson(self::URL.'?q=cuotas')->assertOk();
    }

    public function test_the_snippet_is_plain_text_whatever_the_article_holds(): void
    {
        $this->inForce(RuleKind::Statutes, '2026-05-01', "Artículo 1. Cuotas.\nLas cuotas <script>alert(1)</script> y <b>socios</b>.");

        $snippet = $this->actingAs($this->member())->getJson(self::URL.'?q=cuotas')->assertOk()->json('hits.0.snippet');

        $this->assertIsArray($snippet);
        $this->assertStringContainsString('<script>alert(1)</script> y <b>socios</b>', implode('', array_column($snippet, 'text')));
    }

    public function test_the_search_fails_when_its_source_is_not_registered(): void
    {
        $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES);
        $this->app->instance(SearchSourceRegistryInterface::class, Mockery::mock(SearchSourceRegistryInterface::class, static function (MockInterface $registry): void {
            $registry->shouldReceive('indexedSources')->andReturn([]);
        }));

        $this->actingAs($this->member())->getJson(self::URL.'?q=cuotas')
            ->assertOk()
            ->assertJson(['hits' => [], 'more' => false, 'failed' => true]);
    }

    public function test_the_text_searched_is_checked(): void
    {
        $member = $this->member();

        $this->actingAs($member)->getJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->actingAs($member)->getJson(self::URL.'?q=a')->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->actingAs($member)->getJson(self::URL.'?q='.str_repeat('a', 201))->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->actingAs($member)->getJson(self::URL.'?q[]=cuotas')->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_the_database_answers_when_meilisearch_fails(): void
    {
        $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES);
        $this->app->instance(SiteSearchInterface::class, new FallbackSiteSearch(
            new class implements SiteSearchInterface
            {
                public function search(SiteSearchQueryDTO $query): SiteSearchResultDTO
                {
                    throw new RuntimeException('Meilisearch is down');
                }
            },
            $this->app->make(DatabaseSiteSearch::class),
            new NullLogger,
        ));

        $this->actingAs($this->member())->getJson(self::URL.'?q=cuotas')
            ->assertOk()
            ->assertJsonPath('failed', false)
            ->assertJsonPath('hits.0.url', '/transparencia/estatutos#articulo-2');
    }

    public function test_a_search_that_fails_says_so_and_lists_nothing(): void
    {
        $this->app->instance(SiteSearchInterface::class, new class implements SiteSearchInterface
        {
            public function search(SiteSearchQueryDTO $query): SiteSearchResultDTO
            {
                throw new RuntimeException('Everything is down');
            }
        });

        $this->actingAs($this->member())->getJson(self::URL.'?q=cuotas')
            ->assertOk()
            ->assertJson(['hits' => [], 'more' => false, 'failed' => true]);
    }

    public function test_searches_are_limited_per_account(): void
    {
        $member = $this->member();

        for ($attempt = 0; $attempt < TransparencyServiceProvider::RULES_SEARCHES_PER_MINUTE; $attempt++) {
            $this->actingAs($member)->getJson(self::URL.'?q=cuotas')->assertOk();
        }

        $this->actingAs($member)->getJson(self::URL.'?q=cuotas')->assertTooManyRequests();
        $this->actingAs($this->member())->getJson(self::URL.'?q=cuotas')->assertOk();
    }

    public function test_members_find_the_articles_in_their_own_tab_of_the_site_search(): void
    {
        $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES);

        $this->actingAs($this->member())->get('/buscar?q=cuotas&tipo='.RuleArticleSearchSource::TYPE)
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('type', RuleArticleSearchSource::TYPE)
                ->where('tabs.1', ['key' => RuleArticleSearchSource::TYPE, 'label' => 'Normas de la asociación', 'count' => 1])
                ->where('results.0.title', 'Estatutos · Artículo 2. Cuotas')
                ->where('results.0.typeLabel', 'Artículo de las normas')
                ->where('results.0.url', '/transparencia/estatutos#articulo-2'));
    }

    public function test_nobody_else_finds_them_in_the_site_search(): void
    {
        $this->inForce(RuleKind::Statutes, '2026-05-01', self::STATUTES);

        foreach ([null, UserModel::factory()->create()] as $account) {
            if ($account !== null) {
                $this->actingAs($account);
            }

            $this->get('/buscar?q=cuotas')
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->where('tabs', static fn (Collection $tabs): bool => ! $tabs->contains('key', RuleArticleSearchSource::TYPE))
                    ->where('results', static fn (Collection $results): bool => ! $results->contains('type', RuleArticleSearchSource::TYPE)));
        }
    }

    private function publish(PortalBlock ...$blocks): void
    {
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(public: array_values($blocks)));
    }

    /** In the site's search, not even how many there are */
    private function assertNothingFound(): void
    {
        $this->get('/buscar?q=cuotas')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('tabs', static fn (Collection $tabs): bool => ! $tabs->contains('key', RuleArticleSearchSource::TYPE))
            ->where('results', static fn (Collection $results): bool => ! $results->contains('type', RuleArticleSearchSource::TYPE)));
    }
}
