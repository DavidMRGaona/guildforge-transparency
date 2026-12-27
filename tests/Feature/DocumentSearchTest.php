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
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Infrastructure\Search\DocumentSearchSource;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\Tests\Support\LooksAsReaders;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The published documents in `/buscar`, as each person finds them (searched by the database engine).
 */
final class DocumentSearchTest extends ModuleTestCase
{
    use CreatesAssemblies;
    use CreatesTransparencyDocuments;
    use LooksAsReaders;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(new DateTimeImmutable('2027-01-05 12:00:00'));
        $this->app->instance(SearchIndexWriterInterface::class, new NullSearchIndexWriter);
    }

    public function test_a_member_finds_them_after_the_next_assembly_each_with_its_address(): void
    {
        $next = $this->assembly(['held_at' => '2027-01-09 10:30:00']);
        $this->document(['title' => 'Asamblea general: acta']);
        $this->document(['title' => 'Asamblea general: acta']);
        $this->document(['title' => 'Asamblea en borrador', 'status' => DocumentStatus::Draft->value]);

        $this->actingAs($this->member())->get('/buscar?q=asamblea')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('results.0.url', '/transparencia#transparency-assembly-'.$next->id)
            ->where('tabs', static fn (Collection $tabs): bool => $tabs->firstWhere('key', DocumentSearchSource::TYPE) === ['key' => DocumentSearchSource::TYPE, 'label' => 'Documentos', 'count' => 2])
            ->where('results', static fn (Collection $results): bool => $results->where('type', DocumentSearchSource::TYPE)->pluck('url')->unique()->count() === 2));
    }

    /** Whatever the stored documents say: here, that anybody finds them */
    #[DataProvider('outsiders')]
    public function test_nobody_else_learns_that_there_are_any(string $who): void
    {
        $this->document();
        SearchDocumentModel::query()->where('type', DocumentSearchSource::TYPE)->update(['audience' => SearchAudience::Public->value]);
        $this->lookAs($who);

        $this->assertNothingFound();
    }

    public function test_hidden_not_even_a_member_does(): void
    {
        $this->document();
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(hidden: [PortalBlock::Documents]));
        $this->lookAs('member');

        $this->assertNothingFound();
    }

    private function assertNothingFound(): void
    {
        $this->get('/buscar?q=acta')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('tabs', static fn (Collection $tabs): bool => ! $tabs->contains('key', DocumentSearchSource::TYPE))
            ->where('results', static fn (Collection $results): bool => ! $results->contains('type', DocumentSearchSource::TYPE)));
    }
}
