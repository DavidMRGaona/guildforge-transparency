<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Controllers;

use App\Application\Seo\DTOs\SeoPageDTO;
use App\Application\Seo\Services\SeoMetadataFactoryInterface;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Transparency\Http\Middleware\EnsurePortalPartIsOpen;
use Modules\Transparency\Http\Middleware\LetSearchEnginesIn;
use Modules\Transparency\Http\OwnList;
use Modules\Transparency\Http\PortalPage;
use Modules\Transparency\Http\Responses\MembersOnlyAnswer;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * `/transparencia` (EnsurePortalPartIsOpen decides before this runs): the introduction, the
 * association's rules, the next assembly, who the association is, its board, its members in figures,
 * the grants received, the published documents and the member's requests. Whoever is not a member
 * gets the blocks the board makes public and, of the rest, two names at most and whether there is more.
 */
final class TransparencyPortalController extends Controller
{
    public function __invoke(Request $request, PortalPage $page, SeoMetadataFactoryInterface $seo, MembersOnlyAnswer $refusal): Response|SymfonyResponse
    {
        $reader = EnsurePortalPartIsOpen::readerOf($request);
        $list = OwnList::askedAlone($request);

        // Turning a page of one of the member's lists: nothing else is worked out nor sent
        if ($list instanceof OwnList) {
            if (! $reader->isMember()) {
                return $refusal->to($request, $reader);
            }

            return Inertia::render(OwnList::COMPONENT, $page->listProps($request, $list));
        }

        return Inertia::render(OwnList::COMPONENT, [
            ...$page->props($request, $reader),
            'seo' => $seo->forPage(new SeoPageDTO(
                title: __('transparency::messages.title'),
                description: __($reader->isMember() ? 'transparency::messages.portal.description' : 'transparency::messages.portal.public_description'),
                noindex: ! LetSearchEnginesIn::lists($request),
            ))->toArray(),
        ]);
    }
}
