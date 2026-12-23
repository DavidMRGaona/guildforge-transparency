<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Transparency\Application\Services\PortalAccessInterface;
use Modules\Transparency\Http\Responses\MembersOnlyAnswer;
use Symfony\Component\HttpFoundation\Response;

/**
 * For what only the association's current members read, whatever the settings make public: the
 * documents, the copies of the rules, the calendar and whatever is sent to the board. Runs after
 * `auth` and asks PortalAccessInterface on every request.
 */
final readonly class EnsureAssociationMember
{
    public function __construct(
        private PortalAccessInterface $access,
        private MembersOnlyAnswer $refusal,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $reader = $this->access->readerOf($request->user());

        if (! $reader->isMember()) {
            return $this->refusal->to($request, $reader);
        }

        EnsurePortalPartIsOpen::remember($request, $reader);

        return $next($request);
    }
}
