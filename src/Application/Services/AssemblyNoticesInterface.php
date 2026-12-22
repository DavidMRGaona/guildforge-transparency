<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Closure;
use Modules\Transparency\Domain\Notices\AssemblyPlan;

/**
 * Telling the members when an assembly is called, changes its date, time or place, or is cancelled:
 * ten minutes after the last edit, and only how it ended up; at once when it starts before that. One
 * already past is never told.
 */
interface AssemblyNoticesInterface
{
    /**
     * An assembly was created, edited or deleted, called by the model's own events in the transaction
     * of the save. Nothing while impersonating.
     *
     * @param  AssemblyPlan|null  $before  how it was until then; null for a new one
     */
    public function changed(string $assemblyId, ?AssemblyPlan $before): void;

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
