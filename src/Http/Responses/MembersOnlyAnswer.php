<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Responses;

use App\Application\Seo\DTOs\SeoPageDTO;
use App\Application\Seo\Services\SeoMetadataFactoryInterface;
use App\Http\Middleware\EnsureEmailIsVerifiedWhenRequired;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Transparency\Domain\Enums\PortalReader;
use Symfony\Component\HttpFoundation\Response;

/**
 * What whoever is not a member gets for something only members read, the same whether it exists or
 * not: a visitor is asked to sign in, an account with its email still to verify is sent to verify
 * it (both come back to the page they asked for), and any other account gets the page saying the
 * section is for members, with a 403. JSON callers get the 401 or 403 the site gives them elsewhere.
 */
final readonly class MembersOnlyAnswer
{
    public const string ERROR = 'members_only';

    public function __construct(private SeoMetadataFactoryInterface $seo) {}

    /**
     * @throws AuthenticationException for a visitor: the site answers it as on any page behind `auth`
     */
    public function to(Request $request, PortalReader $reader): Response
    {
        if ($reader === PortalReader::Visitor) {
            throw new AuthenticationException;
        }

        $json = $request->expectsJson() && ! $request->header('X-Inertia');

        if ($reader === PortalReader::Unverified) {
            // The core's own answer, which its middleware gives only on routes with `auth`
            return $json
                ? response()->json(
                    ['message' => __('auth.email_verification_required'), 'error' => EnsureEmailIsVerifiedWhenRequired::JSON_ERROR_CODE],
                    Response::HTTP_FORBIDDEN,
                    [EnsureEmailIsVerifiedWhenRequired::JSON_ERROR_HEADER => '1'],
                )
                : redirect()->guest(route('verification.notice'));
        }

        if ($json) {
            return response()->json(['error' => self::ERROR, 'message' => __('transparency::messages.members_only.body')], 403);
        }

        return Inertia::render('Transparency/MembersOnly', [
            'seo' => $this->seo->forPage(new SeoPageDTO(
                title: __('transparency::messages.members_only.title'),
                noindex: true,
            ))->toArray(),
        ])->toResponse($request)->setStatusCode(403);
    }
}
