<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * On a computer several people use, going back after signing out must not show what a member read:
 * the browser stores no copy of the page, and what Inertia keeps to draw it again is encrypted with
 * a key that signing out throws away. Only for members: a public page goes to everybody else as any
 * other of the site. Runs after EnsureAssociationMember or EnsurePortalPartIsOpen, which tell who is
 * asking.
 */
final readonly class KeepOutOfBrowserHistory
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! EnsurePortalPartIsOpen::readerOf($request)->isMember()) {
            return $next($request);
        }

        Inertia::encryptHistory();
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
