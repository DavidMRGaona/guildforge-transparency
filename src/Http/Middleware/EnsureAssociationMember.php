<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Middleware;

use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Seo\DTOs\SeoPageDTO;
use App\Application\Seo\Services\SeoMetadataFactoryInterface;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Only the association's current members read the portal (LO 1/2002, art. 21.b), asked on every
 * request through the core's membership service: a former member loses access as soon as the role
 * goes. Runs after `auth`. Any other account, holders of `transparency.manage` included (the panel
 * already shows them everything), gets a page saying the section is for members, with a 403; JSON
 * callers get 403 `members_only`. A check that fails keeps the portal closed.
 */
final readonly class EnsureAssociationMember
{
    public const string ERROR = 'members_only';

    public function __construct(
        private AssociationMembershipServiceInterface $membership,
        private SeoMetadataFactoryInterface $seo,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $this->isMember($user)) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['error' => self::ERROR, 'message' => __('transparency::messages.members_only.body')], 403);
        }

        return Inertia::render('Transparency/MembersOnly', [
            'seo' => $this->seo->forPage(new SeoPageDTO(
                title: __('transparency::messages.members_only.title'),
                noindex: true,
            ))->toArray(),
        ])->toResponse($request)->setStatusCode(403);
    }

    private function isMember(Authenticatable $user): bool
    {
        try {
            return $this->membership->isAssociationMember($user);
        } catch (Throwable $exception) {
            // Never the message: only who asked and what failed
            Log::warning('Transparency portal closed: the membership check failed', [
                'user_id' => $user->getAuthIdentifier(),
                'exception' => $exception::class,
            ]);

            return false;
        }
    }
}
