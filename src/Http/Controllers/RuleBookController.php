<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Controllers;

use App\Application\Seo\DTOs\SeoPageDTO;
use App\Application\Seo\Services\SeoMetadataFactoryInterface;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Transparency\Application\Services\RuleBookReaderInterface;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Exceptions\RuleVersionNotFoundException;
use Modules\Transparency\Http\Middleware\EnsurePortalPartIsOpen;
use Modules\Transparency\Http\Middleware\LetSearchEnginesIn;
use Modules\Transparency\Http\Responses\MembersOnlyAnswer;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * `/transparencia/estatutos` and `/transparencia/normas-de-regimen-interno` (EnsurePortalPartIsOpen
 * decides before this runs). Members read the version in force (else the proposal) or the published
 * one asked for with `?version=`; anything else asked for, a draft included, answers the same 404.
 * Whoever is not a member reads the version in force alone, while the board makes it public, and
 * asking for a version, any of them, gets what a page for members gets.
 */
final class RuleBookController extends Controller
{
    public function __invoke(
        Request $request,
        RuleBookReaderInterface $rules,
        SeoMetadataFactoryInterface $seo,
        MembersOnlyAnswer $refusal,
        string $kind,
    ): Response|SymfonyResponse {
        $ruleKind = RuleKind::from($kind);
        $reader = EnsurePortalPartIsOpen::readerOf($request);

        if (! $reader->isMember() && $request->query->has('version')) {
            return $refusal->to($request, $reader);
        }

        $version = $request->query('version');

        if ($version !== null && ! is_string($version)) {
            abort(404);
        }

        try {
            $book = $reader->isMember() ? $rules->book($ruleKind, $version) : $rules->publicBook($ruleKind);
        } catch (RuleVersionNotFoundException) {
            abort(404);
        }

        return Inertia::render('Transparency/RuleBook', [
            'book' => $book->toArray(),
            'pageUrl' => route($ruleKind->routeName(), [], false),
            'portalUrl' => route('transparency.index', [], false),
            'searchUrl' => route('transparency.rules.search', [], false),
            'forMembers' => $reader->isMember(),
            'seo' => $seo->forPage(new SeoPageDTO(
                title: $ruleKind->label(),
                description: __('transparency::messages.rules.portal.description', ['rules' => $ruleKind->label()]),
                noindex: ! LetSearchEnginesIn::lists($request),
            ))->toArray(),
        ]);
    }
}
