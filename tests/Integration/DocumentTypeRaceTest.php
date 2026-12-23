<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration;

use App\Domain\Modules\Repositories\ModuleRepositoryInterface;
use App\Domain\Modules\ValueObjects\ModuleName;
use App\Modules\ModuleLoader;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\Transparency\Application\DTOs\DocumentDataDTO;
use Modules\Transparency\Application\DTOs\DocumentTypeDataDTO;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Application\Services\DocumentTypeServiceInterface;
use Modules\Transparency\Domain\Enums\DocumentRefusal;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentTypeRefusal;
use Modules\Transparency\Domain\Exceptions\DocumentRefusedException;
use Modules\Transparency\Domain\Exceptions\DocumentTypeRefusedException;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentTypeModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\TransparencyDocumentModel;
use Modules\Transparency\Tests\Support\BuildsDocumentTypes;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\PrivateFiles\PrivateFileFixtures;

/**
 * A document given a type while somebody deletes that type, on two real connections (PostgreSQL
 * only: SQLite has no row locks). Whoever comes second waits for the first to commit and then finds
 * what it left, so no document ends with a type that does not exist.
 *
 * Everything is committed, since the second connection has to see it, so the database is made again
 * for whatever test comes next.
 */
final class DocumentTypeRaceTest extends ModuleTestCase
{
    use BuildsDocumentTypes;
    use CreatesTransparencyDocuments;
    use PrivateFileFixtures;

    private const string SECOND = 'document_type_race';

    /** @var list<string> */
    protected array $connectionsToTransact = [];

    protected ?string $moduleName = 'transparency';

    private static bool $databaseReady = false;

    protected function setUp(): void
    {
        // Before the application boots: with no wrapping transaction, booting it on SQLite would
        // leave the in-memory database marked as migrated for the next test classes
        $connection = getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? '');

        if ($connection !== 'pgsql') {
            $this->markTestSkipped('Row locks need PostgreSQL');
        }

        parent::setUp();

        // With no connection to wrap, nothing migrates the database either
        if (! self::$databaseReady) {
            $this->assertSame(0, Artisan::call('migrate:fresh'));
            self::$databaseReady = true;
        }

        // Enabled by the first test for the rest, whose application may have started without it
        $module = app(ModuleRepositoryInterface::class)->findByName(new ModuleName('transparency'));

        if ($module?->isEnabled() === true) {
            app(ModuleLoader::class)->bootModule($module);
        } else {
            $this->discoverModules();
            $this->enableModule('transparency');
        }

        config(['database.connections.'.self::SECOND => config('database.connections.'.config('database.default'))]);
        DB::connection(self::SECOND)->statement("SET lock_timeout = '300ms'");
    }

    protected function tearDown(): void
    {
        // Skipped before the application booted
        if ($this->app === null) {
            return;
        }

        TransparencyDocumentModel::query()->delete();
        DocumentTypeModel::query()->delete();
        DB::purge(self::SECOND);
        $this->removePrivateFileFixtures();

        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$databaseReady) {
            RefreshDatabaseState::$migrated = false;
            self::$databaseReady = false;
        }

        parent::tearDownAfterClass();
    }

    public function test_a_type_is_not_deleted_behind_a_document_being_given_it(): void
    {
        $key = $this->ownType();
        $data = $this->data($key);

        DB::beginTransaction();
        $id = app(DocumentServiceInterface::class)->create($data, $this->pdfFixture());
        $this->assertTrue($this->waitsOnSecond(fn () => $this->types()->delete($key)));
        $this->assertTrue($this->waitsOnSecond(fn () => $this->types()->update($key, DocumentTypeDataDTO::fromInput('Acta', 'Actas', true))));
        DB::commit();

        try {
            $this->types()->delete($key);
            $this->fail('A type with a document was deleted');
        } catch (DocumentTypeRefusedException $exception) {
            $this->assertSame(DocumentTypeRefusal::HasDocuments, $exception->reason);
        }

        $this->assertDatabaseHas('transparency_documents', ['id' => $id, 'type' => $key]);
    }

    public function test_a_document_is_not_given_a_type_being_deleted(): void
    {
        $key = $this->ownType();
        $moving = $this->document(['type' => 'other']);
        $data = $this->data($key);

        DB::beginTransaction();
        $this->types()->delete($key);
        $this->assertTrue($this->waitsOnSecond(fn () => app(DocumentServiceInterface::class)->create($data, $this->pdfFixture())));
        $this->assertTrue($this->waitsOnSecond(fn () => app(DocumentServiceInterface::class)->update($moving->id, $data)));
        // One of another type has nothing to wait for
        $this->assertFalse($this->waitsOnSecond(fn () => app(DocumentServiceInterface::class)->update($moving->id, $this->data('budget', 2026))));
        DB::commit();

        foreach ([fn () => app(DocumentServiceInterface::class)->create($data, $this->pdfFixture()), fn () => app(DocumentServiceInterface::class)->update($moving->id, $data)] as $write) {
            try {
                $write();
                $this->fail('A document was given a type that no longer exists');
            } catch (DocumentRefusedException $exception) {
                $this->assertSame(DocumentRefusal::TypeGone, $exception->reason);
            }
        }

        $this->assertDatabaseMissing('transparency_documents', ['type' => $key]);
    }

    public function test_two_types_created_at_once_do_not_share_a_name(): void
    {
        DB::beginTransaction();
        $this->ownType('Convenio', 'Convenios');
        $this->assertTrue($this->waitsOnSecond(fn () => $this->ownType('convenio', 'Otros convenios')));
        DB::commit();

        $this->expectExceptionObject(new DocumentTypeRefusedException(DocumentTypeRefusal::NameTaken));
        $this->ownType('convenio', 'Otros convenios');
    }

    private function types(): DocumentTypeServiceInterface
    {
        return app(DocumentTypeServiceInterface::class);
    }

    private function data(string $key, ?int $fiscalYear = null): DocumentDataDTO
    {
        return DocumentDataDTO::fromInput('Un documento', $this->typeOf($key), '2026-03-15', $fiscalYear, null, DocumentStatus::Draft, 2026);
    }

    /**
     * Runs it on the second connection; whether it had to wait for a row somebody else holds.
     *
     * @param  Closure(): mixed  $work
     */
    private function waitsOnSecond(Closure $work): bool
    {
        $first = DB::getDefaultConnection();
        DB::setDefaultConnection(self::SECOND);

        try {
            $work();

            return false;
        } catch (QueryException $exception) {
            // 55P03 is lock_not_available: it gave up waiting
            $this->assertSame('55P03', $exception->getCode());

            return true;
        } finally {
            DB::setDefaultConnection($first);
        }
    }
}
