<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Middleware;

use App\Http\Middleware\KeepOutOfSearchEngines;
use Closure;
use Illuminate\Http\Request;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps every answer out of search engines (KeepOutOfSearchEngines) but the one they would list: a
 * public page as a visitor gets it, and only while the settings let them in. Listed ahead of
 * EnsurePortalPartIsOpen, so refusals, redirects and errors are kept out too. What the site answers
 * before the route's own middleware, such as the maintenance page, does not go through here.
 */
final readonly class LetSearchEnginesIn
{
    private const string LISTED = 'transparency.listed';

    public function __construct(
        private PortalSettingsInterface $settings,
        private KeepOutOfSearchEngines $keepOut,
    ) {}

    /**
     * Whether the page being answered may be listed, for its metadata to say the same
     */
    public static function lists(Request $request): bool
    {
        return $request->attributes->get(self::LISTED) === true
            && EnsurePortalPartIsOpen::readerOf($request)->isVisitor();
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(self::LISTED, $this->settings->letsSearchEnginesIn());
        $response = $next($request);

        return self::lists($request) && $response->getStatusCode() === Response::HTTP_OK
            ? $response
            : $this->keepOut->handle($request, static fn (): Response => $response);
    }
}
