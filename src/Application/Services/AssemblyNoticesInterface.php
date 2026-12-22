<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Closure;

/**
 * Telling the members when an assembly is called, changes its date, time or place, or is cancelled:
 * ten minutes after the last edit, and only how it ended up. One already past is never told.
 */
interface AssemblyNoticesInterface
{
    /**
     * An assembly was created, edited or deleted. The model's own events call it; whoever writes
     * with a query, which fires none, calls it in the same transaction. Nothing while impersonating.
     */
    public function changed(string $assemblyId): void;

    /**
     * Runs a save whose changes nobody is told about: they count as told. A notice already waiting
     * about an assembly still called goes out all the same, with the assembly as it is then; one
     * cancelled or deleted silently is not told in any way.
     *
     * @template T
     *
     * @param  Closure(): T  $save
     * @return T
     */
    public function silently(Closure $save): mixed;
}
