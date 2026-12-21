<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Transparency\Application\Services\RuleSearchInterface;
use Modules\Transparency\Http\Requests\SearchRulesRequest;

/**
 * `GET /transparencia/normas/buscar?q=…`, for association members only (EnsureAssociationMember
 * decides before this runs): the articles of the statutes and the internal rules that match, as
 * JSON for the search box of the portal and of the rules' pages. Kept by no cache.
 */
final class RuleSearchController extends Controller
{
    public function __invoke(SearchRulesRequest $request, RuleSearchInterface $search): JsonResponse
    {
        return response()
            ->json($search->search($request->searchQuery(), $request->user())->toArray())
            ->header('Cache-Control', 'no-store, private');
    }
}
