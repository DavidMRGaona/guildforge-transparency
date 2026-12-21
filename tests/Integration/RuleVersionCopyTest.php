<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Application\Media\Contracts\ShowsMediaPreviews;
use App\Application\Media\Services\MediaIndexerInterface;
use App\Application\Media\Services\MediaSourceRegistryInterface;
use App\Application\PrivateFiles\DTOs\StoredPrivateFileDTO;
use App\Application\PrivateFiles\Services\PrivateFileStoreInterface;
use App\Domain\Media\ValueObjects\MediaFileId;
use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use App\Domain\PrivateFiles\PrivateFileRefusal;
use App\Domain\PrivateFiles\PrivateFileRules;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\Log;
use Mockery;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Enums\RuleVersionRefusal;
use Modules\Transparency\Domain\Exceptions\RuleVersionNotFoundException;
use Modules\Transparency\Domain\Exceptions\RuleVersionRefusedException;
use Modules\Transparency\Domain\RuleCopyRules;
use Modules\Transparency\Filament\Media\RuleVersionCopyMediaSource;
use Modules\Transparency\Filament\Resources\RuleVersionResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;
use Modules\Transparency\Tests\Support\ActsWithTransparencyPermissions;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\Tests\Support\RecordingMediaIndexer;
use Modules\Transparency\Tests\Support\StoreRunningAfterStoring;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\PrivateFiles\PrivateFileFixtures;

/**
 * The PDF of a version's certified or registered copy: kept by the core's private store under the
 * module's own folder, only PDF, let go of when it is replaced, removed or its version deleted.
 */
final class RuleVersionCopyTest extends ModuleTestCase
{
    use ActsWithTransparencyPermissions;
    use CreatesRuleVersions;
    use CreatesTransparencyDocuments;
    use PrivateFileFixtures;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(new DateTimeImmutable('2027-03-10 12:00:00'));
    }

    protected function tearDown(): void
    {
        $this->removePrivateFileFixtures();

        parent::tearDown();
    }

    public function test_a_pdf_is_kept_in_the_module_folder_with_only_its_path_and_size(): void
    {
        $id = $this->inForce(RuleKind::Statutes, '2026-05-01');

        $this->service()->attachCopy($id, $this->pdfFixture('copia'));

        $version = RuleVersionModel::query()->findOrFail($id);
        $this->assertIsString($version->copy_path);
        $this->assertStringStartsWith(RuleCopyRules::FOLDER, $version->copy_path);
        $this->assertTrue(PrivateFileRules::isPath($version->copy_path));
        $this->assertSame(strlen($this->privateStore()->files[$version->copy_path]['contents']), $version->copy_bytes);
    }

    public function test_only_a_pdf_is_accepted(): void
    {
        $id = $this->draft(RuleKind::InternalRules);

        try {
            $this->service()->attachCopy($id, $this->xlsxFixture());
            $this->fail('A spreadsheet was kept as the copy');
        } catch (PrivateFileRefusedException $exception) {
            $this->assertSame(PrivateFileRefusal::KindNotAccepted, $exception->reason);
        }

        $this->assertNull(RuleVersionModel::query()->findOrFail($id)->copy_path);
        $this->assertSame([], $this->privateStore()->files);
    }

    public function test_replacing_the_copy_lets_go_of_the_previous_one(): void
    {
        $id = $this->inForce(RuleKind::Statutes, '2026-05-01');
        $this->service()->attachCopy($id, $this->pdfFixture('primera'));
        $first = (string) RuleVersionModel::query()->findOrFail($id)->copy_path;

        $this->service()->attachCopy($id, $this->pdfFixture('segunda'));

        $second = RuleVersionModel::query()->findOrFail($id)->copy_path;
        $this->assertNotSame($first, $second);
        $this->assertSame([$first], $this->privateStore()->released);
        $this->assertSame([(string) $second], array_keys($this->privateStore()->files));
    }

    public function test_removing_the_copy_lets_go_of_it(): void
    {
        $id = $this->inForce(RuleKind::Statutes, '2026-05-01');
        $this->service()->attachCopy($id, $this->pdfFixture());
        $path = (string) RuleVersionModel::query()->findOrFail($id)->copy_path;

        $this->service()->removeCopy($id);

        $version = RuleVersionModel::query()->findOrFail($id);
        $this->assertNull($version->copy_path);
        $this->assertNull($version->copy_bytes);
        $this->assertSame([$path], $this->privateStore()->released);
    }

    public function test_deleting_a_version_lets_go_of_its_copy(): void
    {
        $id = $this->draft(RuleKind::Statutes);
        $this->service()->attachCopy($id, $this->pdfFixture());
        $path = (string) RuleVersionModel::query()->findOrFail($id)->copy_path;

        $this->service()->delete($id);

        $this->assertNull(RuleVersionModel::query()->find($id));
        $this->assertSame([$path], $this->privateStore()->released);
    }

    public function test_while_the_store_refuses_nothing_changes(): void
    {
        $id = $this->draft(RuleKind::Statutes);
        $this->service()->attachCopy($id, $this->pdfFixture());
        $path = RuleVersionModel::query()->findOrFail($id)->copy_path;
        $this->privateStore()->impersonating = true;

        foreach ([fn () => $this->service()->removeCopy($id), fn () => $this->service()->delete($id), fn () => $this->service()->attachCopy($id, $this->pdfFixture('otra'))] as $change) {
            try {
                $change();
                $this->fail('The store refused and something changed');
            } catch (PrivateFileRefusedException $exception) {
                $this->assertSame(PrivateFileRefusal::Impersonating, $exception->reason);
            }
        }

        $this->assertSame($path, RuleVersionModel::query()->findOrFail($id)->copy_path);
    }

    public function test_an_unknown_version_stores_nothing(): void
    {
        try {
            $this->service()->attachCopy('0195f0c8-0000-7000-8000-000000000000', $this->pdfFixture());
            $this->fail('A copy was stored for a version that does not exist');
        } catch (RuleVersionNotFoundException) {
        }

        $this->assertSame([], $this->privateStore()->files);
    }

    public function test_a_proposal_takes_no_copy(): void
    {
        $id = $this->proposed(RuleKind::Statutes, '2027-04-20');

        try {
            $this->service()->attachCopy($id, $this->pdfFixture());
            $this->fail('A proposal kept a certified copy');
        } catch (RuleVersionRefusedException $exception) {
            $this->assertSame(RuleVersionRefusal::CopyNotForProposals, $exception->reason);
        }

        $this->assertNull(RuleVersionModel::query()->findOrFail($id)->copy_path);
        $this->assertSame([], $this->privateStore()->files);
    }

    public function test_a_version_deleted_while_its_new_copy_was_stored_lets_go_of_the_new_file_only(): void
    {
        $id = $this->draft(RuleKind::Statutes);
        $this->service()->attachCopy($id, $this->pdfFixture('primera'));
        $previous = (string) RuleVersionModel::query()->findOrFail($id)->copy_path;
        $memory = $this->privateStore();
        $stored = $this->storeDoingMeanwhile(static function () use ($id): void {
            // Another request deletes the row, not through the service: the previous file stays put
            RuleVersionModel::query()->whereKey($id)->delete();
        });

        try {
            $this->service()->attachCopy($id, $this->pdfFixture('segunda'));
            $this->fail('A copy was kept for a version deleted meanwhile');
        } catch (RuleVersionNotFoundException) {
            $this->addToAssertionCount(1);
        }

        $this->assertCount(1, $stored->paths);
        $this->assertNotSame($previous, $stored->paths[0]);
        $this->assertSame($stored->paths, $memory->released);
        $this->assertArrayHasKey($previous, $memory->files);
    }

    public function test_a_version_proposed_while_its_new_copy_was_stored_keeps_the_one_it_had(): void
    {
        $id = $this->draft(RuleKind::Statutes);
        $this->service()->attachCopy($id, $this->pdfFixture('primera'));
        $previous = RuleVersionModel::query()->findOrFail($id)->copy_path;
        $memory = $this->privateStore();
        $stored = $this->storeDoingMeanwhile(function () use ($id): void {
            $this->service()->propose($id, new DateTimeImmutable('2027-04-20'));
        });

        try {
            $this->service()->attachCopy($id, $this->pdfFixture('segunda'));
            $this->fail('A copy was kept for a version proposed meanwhile');
        } catch (RuleVersionRefusedException $exception) {
            $this->assertSame(RuleVersionRefusal::CopyNotForProposals, $exception->reason);
        }

        $this->assertSame($previous, RuleVersionModel::query()->findOrFail($id)->copy_path);
        $this->assertSame($stored->paths, $memory->released);
    }

    public function test_a_new_copy_the_store_cannot_let_go_of_is_logged_and_the_failure_still_surfaces(): void
    {
        $log = Log::spy();
        $id = $this->draft(RuleKind::Statutes);
        $memory = $this->privateStore();
        $stored = $this->storeDoingMeanwhile(static function () use ($id, $memory): void {
            RuleVersionModel::query()->whereKey($id)->delete();
            $memory->impersonating = true;
        });

        try {
            $this->service()->attachCopy($id, $this->pdfFixture());
            $this->fail('A copy was kept for a version deleted meanwhile');
        } catch (RuleVersionNotFoundException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame([], $memory->released);
        $log->shouldHaveReceived('warning')
            ->with('Transparency rules copy left unused after a failed save', Mockery::on(
                static fn (array $context): bool => $context === ['path' => $stored->paths[0], 'exception' => PrivateFileRefusedException::class],
            ))
            ->once();
    }

    public function test_the_index_is_refreshed_when_the_copy_or_its_dates_change_and_when_the_version_goes(): void
    {
        $indexer = new RecordingMediaIndexer;
        $this->app->instance(MediaIndexerInterface::class, $indexer);
        $id = $this->draft(RuleKind::Statutes);
        $this->assertSame(0, $indexer->calls());

        $this->service()->attachCopy($id, $this->pdfFixture());
        $this->assertSame([[RuleVersionCopyMediaSource::TYPE, $id]], $indexer->refreshed);

        // What the library does not show changes nothing in the index
        RuleVersionModel::query()->findOrFail($id)->update(['name' => 'Otro nombre', 'source_text' => $this->ruleText(2)]);
        $this->assertSame(1, $indexer->calls());

        $this->service()->propose($id, new DateTimeImmutable('2027-04-20'));
        $this->service()->withdraw($id);
        $this->assertSame(3, $indexer->calls());

        $this->service()->bringIntoForce($id, new DateTimeImmutable('2026-05-01'));
        $this->assertSame(4, $indexer->calls());

        $this->service()->removeCopy($id);
        $this->assertSame(5, $indexer->calls());
        $this->assertSame([RuleVersionCopyMediaSource::TYPE, $id], $indexer->last());

        $draft = $this->draft(RuleKind::InternalRules);
        $this->service()->delete($draft);
        $this->assertSame(6, $indexer->calls());
        $this->assertSame([RuleVersionCopyMediaSource::TYPE, $draft], $indexer->last());
    }

    public function test_the_module_registers_a_visible_source_for_the_copies_without_previews(): void
    {
        $source = app(MediaSourceRegistryInterface::class)->claimingSource(new MediaFileId(RuleCopyRules::FOLDER.'0195f0c8-0000-7000-8000-000000000000'));

        $this->assertInstanceOf(RuleVersionCopyMediaSource::class, $source);
        $this->assertSame('transparency.rule-copies', $source->type());
        $this->assertFalse($source->hidden());
        $this->assertNotContains(ShowsMediaPreviews::class, class_implements($source));
    }

    /**
     * Whoever opens the library need not be a member: never the name the board wrote.
     */
    public function test_a_copy_is_named_by_kind_and_date_in_the_library(): void
    {
        $this->registerOnAdminPanel([RuleVersionResource::class]);
        $inForce = $this->inForce(RuleKind::Statutes, '2026-05-01', name: 'Estatutos con datos');
        $draft = $this->draft(RuleKind::InternalRules, name: 'Borrador secreto');
        $this->service()->attachCopy($inForce, $this->pdfFixture('a'));
        $this->service()->attachCopy($draft, $this->pdfFixture('b'));
        $source = app(RuleVersionCopyMediaSource::class);

        $this->assertSame('Estatutos · 01/05/2026', $source->usagesFor($inForce)[0]->title);
        $this->assertSame('Normas de régimen interno · 10/03/2027', $source->usagesFor($draft)[0]->title);
        $this->assertTrue($source->usesFile(new MediaFileId((string) RuleVersionModel::query()->findOrFail($draft)->copy_path)));

        $this->assertNull($source->editUrl($inForce, $this->panelAccountWith([])));
        $this->assertSame(
            RuleVersionResource::getUrl('edit', ['record' => $inForce]),
            $source->editUrl($inForce, $this->panelAccountWith([TransparencyPermissions::MANAGE])),
        );
    }

    private function service(): RuleVersionServiceInterface
    {
        return app(RuleVersionServiceInterface::class);
    }

    /**
     * Binds a store that runs `$meanwhile` right after storing, as another request could, and
     * keeps the paths it stored.
     *
     * @return object{paths: list<string>}
     */
    private function storeDoingMeanwhile(Closure $meanwhile): object
    {
        $stored = new class
        {
            /** @var list<string> */
            public array $paths = [];
        };
        $this->app->instance(PrivateFileStoreInterface::class, new StoreRunningAfterStoring(
            $this->privateStore(),
            static function (StoredPrivateFileDTO $file) use ($stored, $meanwhile): void {
                $stored->paths[] = $file->path;
                $meanwhile();
            },
        ));

        return $stored;
    }
}
