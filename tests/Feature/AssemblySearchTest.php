<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Domain\Search\Enums\SearchAudience;
use App\Infrastructure\Search\Index\NullSearchIndexWriter;
use App\Infrastructure\Search\Index\SearchIndexWriterInterface;
use App\Infrastructure\Search\Persistence\Eloquent\Models\SearchDocumentModel;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Infrastructure\Search\AssemblySearchSource;
use Modules\Transparency\Infrastructure\Search\RuleArticleSearchSource;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\LooksAsReaders;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The assemblies in `/buscar`, as each person finds them (searched by the database engine).
 */
final class AssemblySearchTest extends ModuleTestCase
{
    use CreatesAssemblies;
    use CreatesRuleVersions;
    use LooksAsReaders;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(new DateTimeImmutable('2027-01-05 12:00:00'));
        $this->app->instance(SearchIndexWriterInterface::class, new NullSearchIndexWriter);
    }

    public function test_the_next_assembly_goes_first_then_the_rules_and_then_the_ones_held(): void
    {
        $this->inForce(RuleKind::Statutes, '2026-05-01', "Artículo 14. La Asamblea General.\nLa Asamblea General es el órgano supremo.");
        $held = $this->assembly(['held_at' => '2026-01-10 10:30:00', 'status' => AssemblyStatus::Held->value]);
        $next = $this->assembly(['held_at' => '2027-01-09 10:30:00']);

        $this->actingAs($this->member())->get('/buscar?q=asamblea')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('tabs', static fn (Collection $tabs): bool => $tabs->firstWhere('key', AssemblySearchSource::TYPE) === ['key' => AssemblySearchSource::TYPE, 'label' => 'Asambleas', 'count' => 2])
            ->where('results', static fn (Collection $results): bool => $results->whereIn('type', [AssemblySearchSource::TYPE, RuleArticleSearchSource::TYPE])->pluck('url')->values()->all() === [
                '/transparencia#transparency-assembly-'.$next->id,
                '/transparencia/estatutos#articulo-14',
                '/transparencia#transparency-assembly-'.$held->id,
            ])
            ->where('results.0.typeLabel', 'Asamblea')
            ->where('results.0.pastLabel', null)
            ->where('results', static fn (Collection $results): bool => $results->firstWhere('url', '/transparencia#transparency-assembly-'.$held->id)['pastLabel'] === 'Celebrada'));
    }

    #[DataProvider('waysToAsk')]
    public function test_a_member_finds_the_next_one_in_other_words(string $words): void
    {
        $next = $this->assembly(['held_at' => '2027-01-09 10:30:00']);

        $this->actingAs($this->member())->get('/buscar?q='.urlencode($words))
            ->assertInertia(fn (Assert $page): Assert => $page->where('results.0.url', '/transparencia#transparency-assembly-'.$next->id));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function waysToAsk(): iterable
    {
        yield 'the next one' => ['próxima asamblea'];
        yield 'its call' => ['convocatoria'];
        yield 'its agenda' => ['orden del día'];
        yield 'its year' => ['asamblea 2027'];
        yield 'an item' => ['cuentas del ejercicio'];
    }

    #[DataProvider('outsiders')]
    public function test_nobody_else_learns_that_there_are_any(string $who): void
    {
        $this->assembly(['held_at' => '2027-01-09 10:30:00']);
        $this->assembly(['held_at' => '2026-01-10 10:30:00', 'status' => AssemblyStatus::Held->value]);
        $this->lookAs($who);

        $this->assertNothingFound();
    }

    /** A stored document that says anybody finds it, as an index that lags behind would */
    public function test_what_is_stored_never_decides_who_finds_it(): void
    {
        $this->assembly(['held_at' => '2027-01-09 10:30:00']);
        SearchDocumentModel::query()->where('type', AssemblySearchSource::TYPE)->update(['audience' => SearchAudience::Public->value]);

        $this->assertNothingFound();
    }

    public function test_with_both_blocks_hidden_not_even_a_member_does(): void
    {
        $this->assembly(['held_at' => '2027-01-09 10:30:00']);
        $this->assembly(['held_at' => '2026-01-10 10:30:00', 'status' => AssemblyStatus::Held->value]);
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(hidden: [PortalBlock::Assembly, PortalBlock::HeldAssemblies]));
        $this->lookAs('member');

        $this->assertNothingFound();
    }

    private function assertNothingFound(): void
    {
        $this->get('/buscar?q=asamblea')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('tabs', static fn (Collection $tabs): bool => ! $tabs->contains('key', AssemblySearchSource::TYPE))
            ->where('results', static fn (Collection $results): bool => ! $results->contains('type', AssemblySearchSource::TYPE)));
    }
}
