<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Controllers;

use App\Application\Seo\DTOs\SeoPageDTO;
use App\Application\Seo\Services\SeoMetadataFactoryInterface;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Transparency\Http\OwnList;
use Modules\Transparency\Http\PortalPage;

/**
 * `/transparencia`, for association members only (EnsureAssociationMember decides before this runs):
 * the introduction, the association's rules, the next assembly, who the association is, its board,
 * its members in figures, the grants received, the published documents and the member's requests.
 */
final class TransparencyPortalController extends Controller
{
    public function __invoke(Request $request, PortalPage $page, SeoMetadataFactoryInterface $seo): Response
    {
        $list = OwnList::askedAlone($request);

        // Turning a page of one of the member's lists: nothing else is worked out nor sent
        if ($list instanceof OwnList) {
            return Inertia::render(OwnList::COMPONENT, $page->listProps($request, $list));
        }

        return Inertia::render(OwnList::COMPONENT, [
            ...$page->props($request),
            'seo' => $seo->forPage(new SeoPageDTO(
                title: __('transparency::messages.title'),
                description: __('transparency::messages.portal.description'),
                noindex: true,
            ))->toArray(),
        ]);
    }
}
