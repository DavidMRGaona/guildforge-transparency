<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Controllers;

use App\Application\Seo\DTOs\SeoPageDTO;
use App\Application\Seo\Services\SeoMetadataFactoryInterface;
use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use App\Domain\PrivateFiles\Exceptions\PrivateFileUnavailableException;
use App\Http\Responses\PrivateFileResponder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Modules\Transparency\Application\DTOs\DownloadableDocumentDTO;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * `/transparencia/documentos/{document}`, for association members only (EnsureAssociationMember runs
 * first, on every request): the site reads the file from the core's private store and hands it over
 * itself, so the browser never gets an address of the store. A document that does not exist, a
 * draft and a malformed id answer the very same 404. A store that fails answers 503 with a page of
 * the module saying the document is not available now, never with the reason.
 */
final class TransparencyDocumentDownloadController extends Controller
{
    public function __invoke(
        Request $request,
        string $document,
        PublishedDocumentsInterface $documents,
        PrivateFileResponder $responder,
        SeoMetadataFactoryInterface $seo,
    ): Response {
        $found = $documents->find($document);

        if (! $found instanceof DownloadableDocumentDTO) {
            abort(404);
        }

        try {
            return $responder->respond($found->filePath, $found->kind, $found->title);
        } catch (PrivateFileRefusedException|PrivateFileUnavailableException $exception) {
            // Never the message: it may name the store's address
            Log::warning('Transparency document could not be read from the private store', [
                'document_id' => $found->id,
                'exception' => $exception::class,
            ]);

            return Inertia::render('Transparency/DocumentUnavailable', [
                'seo' => $seo->forPage(new SeoPageDTO(
                    title: __('transparency::messages.documents.unavailable.title'),
                    noindex: true,
                ))->toArray(),
            ])->toResponse($request)->setStatusCode(503);
        }
    }
}
