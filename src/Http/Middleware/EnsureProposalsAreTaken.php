<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * While the settings do not take proposals for the agenda the server refuses them: a page left
 * open, or a call made by hand, goes back to the portal with the
 * error `closed`, which the open form shows without losing what was written; JSON callers get 403
 * `proposals_closed`. Runs after EnsureAssociationMember and before the limit, so a refused proposal
 * uses up no attempt.
 */
final readonly class EnsureProposalsAreTaken
{
    public const string ERROR = 'proposals_closed';

    public function __construct(private PortalSettingsInterface $settings) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->settings->takesAgendaProposals()) {
            return $next($request);
        }

        $message = __('transparency::messages.proposals.closed');

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['error' => self::ERROR, 'message' => $message], 403);
        }

        return redirect()->route('transparency.index')->withErrors(['closed' => $message]);
    }
}
