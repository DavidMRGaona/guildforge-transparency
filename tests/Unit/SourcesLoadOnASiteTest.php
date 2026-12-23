<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * On a site only `src/` is loaded: seeders are while the module is enabled, and tests are not even in
 * the package. A class of theirs named from the sources is there in these tests and missing there.
 */
final class SourcesLoadOnASiteTest extends TestCase
{
    public function test_the_sources_name_no_class_from_outside_them(): void
    {
        $naming = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../src', FilesystemIterator::SKIP_DOTS)) as $file) {
            if (preg_match('/Modules\\\\Transparency\\\\(Database|Tests)\\\\/', (string) file_get_contents($file->getPathname())) === 1) {
                $naming[] = $file->getFilename();
            }
        }

        $this->assertSame([], $naming);
    }
}
