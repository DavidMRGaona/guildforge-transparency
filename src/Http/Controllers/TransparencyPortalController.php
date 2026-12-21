<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Controllers;

use App\Application\Seo\DTOs\SeoPageDTO;
use App\Application\Seo\Services\SeoMetadataFactoryInterface;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Transparency\Application\DTOs\BoardEntryDTO;
use Modules\Transparency\Application\DTOs\PortalDocumentGroupDTO;
use Modules\Transparency\Application\DTOs\PortalGrantYearDTO;
use Modules\Transparency\Application\DTOs\RuleBookSummaryDTO;
use Modules\Transparency\Application\DTOs\UpcomingAssemblyDTO;
use Modules\Transparency\Application\Services\BoardRosterInterface;
use Modules\Transparency\Application\Services\DocumentRequestServiceInterface;
use Modules\Transparency\Application\Services\PortalAssembliesInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Modules\Transparency\Application\Services\PublishedGrantsInterface;
use Modules\Transparency\Application\Services\RuleBookReaderInterface;
use Modules\Transparency\Domain\ValueObjects\RequestText;

/**
 * `/transparencia`, for association members only (EnsureAssociationMember decides before this runs):
 * the portal: the introduction written in the settings, already cut on the server into lines of text
 * and links, the association's rules (statutes and internal rules) in force, the assemblies of the
 * next day with one still called, the board's positions
 * in force today, the grants received by year and the published documents grouped by kind.
 */
final class TransparencyPortalController extends Controller
{
    public function __invoke(
        Request $request,
        PortalSettingsInterface $settings,
        RuleBookReaderInterface $rules,
        PortalAssembliesInterface $assemblies,
        BoardRosterInterface $board,
        PublishedDocumentsInterface $documents,
        PublishedGrantsInterface $grants,
        DocumentRequestServiceInterface $requests,
        SeoMetadataFactoryInterface $seo,
    ): Response {
        return Inertia::render('Transparency/Index', [
            'introduction' => $settings->introduction()->lines(),
            'rules' => array_map(static fn (RuleBookSummaryDTO $summary): array => $summary->toArray(), $rules->summaries()),
            'documents' => array_map(static fn (PortalDocumentGroupDTO $group): array => $group->toArray(), $documents->groups()),
            // «Próxima asamblea»: those of the next day with one still called, or none
            'assemblies' => array_map(static fn (UpcomingAssemblyDTO $assembly): array => $assembly->toArray(), $assemblies->nextDay()),
            'grants' => array_map(static fn (PortalGrantYearDTO $year): array => $year->toArray(), $grants->years()),
            'board' => array_map(static fn (BoardEntryDTO $entry): array => $entry->toArray(), $board->current($request->user())),
            // «Pedir documentación»: only the signed-in member's own requests, never anybody else's
            'documentRequests' => array_map(
                static fn ($own): array => $own->toArray(),
                $requests->ownRequests((string) $request->user()?->getAuthIdentifier()),
            ),
            'requestUrl' => route('transparency.requests.store', absolute: false),
            'rulesSearchUrl' => route('transparency.rules.search', absolute: false),
            'requestLimits' => [
                'document' => RequestText::DOCUMENT_MAX_LENGTH,
                'purpose' => RequestText::PURPOSE_MAX_LENGTH,
            ],
            'seo' => $seo->forPage(new SeoPageDTO(
                title: __('transparency::messages.title'),
                description: __('transparency::messages.portal.description'),
                noindex: true,
            ))->toArray(),
        ]);
    }
}
