<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Domain\Search\Enums\SearchAudience;
use App\Infrastructure\Search\Index\NullSearchIndexWriter;
use App\Infrastructure\Search\Index\SearchIndexWriterInterface;
use App\Infrastructure\Search\Persistence\Eloquent\Models\SearchDocumentModel;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Infrastructure\Search\PortalBlockSearchSource;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use Modules\Transparency\Tests\Support\CreatesGrants;
use Modules\Transparency\Tests\Support\LooksAsReaders;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The blocks about the association in `/buscar`, as each person finds them (searched by the database
 * engine).
 */
final class PortalBlockSearchTest extends ModuleTestCase
{
    use CreatesBoardMembers;
    use CreatesGrants;
    use LooksAsReaders;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(SearchIndexWriterInterface::class, new NullSearchIndexWriter);
        $this->boardMember('Presidencia', 'Ana Ejemplo');
        $this->grant('Presidencia de la Diputación', 2025, 1000);
    }

    public function test_a_member_finds_the_blocks_for_members(): void
    {
        $this->lookAs('member');

        $this->assertFound('presidencia', ['/transparencia#transparency-board-title', '/transparencia#transparency-grants-title']);
        $this->assertFound('ana ejemplo', []);
    }

    /** Whatever the stored documents say: here, that anybody finds both */
    #[DataProvider('outsiders')]
    public function test_anybody_else_finds_only_what_is_public(string $who): void
    {
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(public: [PortalBlock::Grants]));
        SearchDocumentModel::query()->where('type', PortalBlockSearchSource::TYPE)->update(['audience' => SearchAudience::Public->value]);
        $this->lookAs($who);

        $this->assertFound('presidencia', ['/transparencia#transparency-grants-title']);
    }

    /**
     * @param  list<string>  $urls
     */
    private function assertFound(string $words, array $urls): void
    {
        $this->get('/buscar?q='.urlencode($words))->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('tabs', static fn (Collection $tabs): bool => ($tabs->firstWhere('key', PortalBlockSearchSource::TYPE)['count'] ?? 0) === count($urls))
            ->where('results', static fn (Collection $results): bool => $results->where('type', PortalBlockSearchSource::TYPE)->pluck('url')->sort()->values()->all() === $urls));
    }
}
