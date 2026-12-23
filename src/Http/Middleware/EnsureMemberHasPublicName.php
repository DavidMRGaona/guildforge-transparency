<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Middleware;

use App\Http\Middleware\EnsurePublicNameIsChosen;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the pages that may be public: a member without a public name chooses one before reading them,
 * as on any page of the site behind `auth`, and comes back. Otherwise they would write to the board
 * from the portal and lose the text when sending it. Whoever is not a member reads what is public
 * without being asked. Runs after EnsurePortalPartIsOpen, which tells who is asking.
 *
 * Whether to ask, and how, is decided by the core's middleware, which acts only on routes with
 * `auth`: it is given the request as if this one had it.
 */
final readonly class EnsureMemberHasPublicName
{
    public function __construct(private EnsurePublicNameIsChosen $publicName) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! EnsurePortalPartIsOpen::readerOf($request)->isMember()) {
            return $next($request);
        }

        $behindAuth = clone $request;
        $behindAuth->setRouteResolver(static fn (): Route => new Route(['GET'], $request->path(), ['middleware' => ['auth']]));

        return $this->publicName->handle($behindAuth, static fn (): Response => $next($request));
    }
}
