<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Controllers;

use App\Application\Seo\DTOs\SeoPageDTO;
use App\Application\Seo\Services\SeoMetadataFactoryInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Transparency\Application\DTOs\DocumentSearchDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Modules\Transparency\Domain\Enums\PortalBlock;

/**
 * `/transparencia/documentos`, for association members only (EnsureAssociationMember decides before
 * this runs): the published documents, searched and filtered by the address and a page at a time.
 * With the block hidden in the settings it leads to the portal: a notice delivered before, or a
 * saved address, still opens something.
 */
final class TransparencyDocumentsController extends Controller
{
    public function __invoke(
        Request $request,
        PortalSettingsInterface $settings,
        PublishedDocumentsInterface $documents,
        SeoMetadataFactoryInterface $seo,
    ): Response|RedirectResponse {
        // For now only: the board may show it again
        if (! $settings->shows(PortalBlock::Documents)) {
            return redirect()->route('transparency.index');
        }

        return Inertia::render('Transparency/Documents', [
            'documents' => $documents->search(DocumentSearchDTO::fromQuery($request->query->all()))->toArray(),
            'pageUrl' => route('transparency.documents.index', absolute: false),
            'portalUrl' => route('transparency.index', absolute: false),
            'seo' => $seo->forPage(new SeoPageDTO(
                title: __('transparency::messages.documents.page.title'),
                description: __('transparency::messages.documents.page.description'),
                noindex: true,
            ))->toArray(),
        ]);
    }
}
