<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Closure;
use Modules\Transparency\Domain\Notices\AssemblyPlan;

/**
 * Telling the members when an assembly is called, changes its date, time, second call, place or link
 * to attend online, or is cancelled: ten minutes after the last edit, and only how it ended up; at once
 * when one of its calls starts before that. Nothing once its last call has started, nor once it is held.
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
     * about an assembly still called goes out all the same, with the assembly as it is then, and at
     * once when it now starts too soon to wait; one cancelled or deleted silently is not told in any way.
     *
     * @template T
     *
     * @param  Closure(): T  $save
     * @return T
     */
    public function silently(Closure $save): mixed;
}
