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

/**
 * `/transparencia/estatutos` and `/transparencia/normas-de-regimen-interno`, for association members
 * only (EnsureAssociationMember decides before this runs): the version in force (else the proposal)
 * or the published one asked for with `?version=`. Anything else asked for, a draft included,
 * answers the same 404.
 */
final class RuleBookController extends Controller
{
    public function __invoke(Request $request, RuleBookReaderInterface $reader, SeoMetadataFactoryInterface $seo, string $kind): Response
    {
        $ruleKind = RuleKind::from($kind);
        $version = $request->query('version');

        if ($version !== null && ! is_string($version)) {
            abort(404);
        }

        try {
            $book = $reader->book($ruleKind, $version);
        } catch (RuleVersionNotFoundException) {
            abort(404);
        }

        return Inertia::render('Transparency/RuleBook', [
            'book' => $book->toArray(),
            'pageUrl' => route($ruleKind->routeName(), [], false),
            'portalUrl' => route('transparency.index', [], false),
            'searchUrl' => route('transparency.rules.search', [], false),
            'seo' => $seo->forPage(new SeoPageDTO(
                title: $ruleKind->label(),
                description: __('transparency::messages.rules.portal.description', ['rules' => $ruleKind->label()]),
                noindex: true,
            ))->toArray(),
        ]);
    }
}
