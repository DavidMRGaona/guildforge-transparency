<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Symfony\Component\HttpFoundation\Response;

/**
 * With «Preguntar a la junta» hidden in the settings the server takes no requests either: a page left
 * open, or a call made by hand, goes back to the portal with the
 * error `closed`, which the open form shows without losing what was written; JSON callers get 403
 * `requests_closed`. Runs after EnsureAssociationMember and before the limit, so a refused request
 * uses up no attempt.
 */
final readonly class EnsureRequestsAreTaken
{
    public const string ERROR = 'requests_closed';

    public function __construct(private PortalSettingsInterface $settings) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->settings->shows(PortalBlock::Requests)) {
            return $next($request);
        }

        $message = __('transparency::messages.requests.closed');

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['error' => self::ERROR, 'message' => $message], 403);
        }

        return redirect()->route('transparency.index')->withErrors(['closed' => $message]);
    }
}
