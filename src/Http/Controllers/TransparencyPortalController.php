<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Controllers;

use App\Application\Seo\DTOs\SeoPageDTO;
use App\Application\Seo\Services\SeoMetadataFactoryInterface;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Transparency\Application\DTOs\PortalDocumentGroupDTO;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;

/**
 * `/transparencia`, for association members only (EnsureAssociationMember decides before this runs):
 * the portal: the introduction written in the settings, already cut on the server into lines of text
 * and links, and the published documents grouped by kind.
 */
final class TransparencyPortalController extends Controller
{
    public function __invoke(PortalSettingsInterface $settings, PublishedDocumentsInterface $documents, SeoMetadataFactoryInterface $seo): Response
    {
        return Inertia::render('Transparency/Index', [
            'introduction' => $settings->introduction()->lines(),
            'documents' => array_map(static fn (PortalDocumentGroupDTO $group): array => $group->toArray(), $documents->groups()),
            'seo' => $seo->forPage(new SeoPageDTO(
                title: __('transparency::messages.title'),
                description: __('transparency::messages.portal.description'),
                noindex: true,
            ))->toArray(),
        ]);
    }
}
