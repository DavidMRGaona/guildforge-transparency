<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Transparency\Application\DTOs\DownloadableDocumentDTO;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Modules\Transparency\Http\Responses\PrivateDocumentDownload;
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
        PrivateDocumentDownload $download,
    ): Response {
        $found = $documents->find($document);

        if (! $found instanceof DownloadableDocumentDTO) {
            abort(404);
        }

        return $download->respond($request, $found, 'Transparency document could not be read from the private store', ['document_id' => $found->id]);
    }
}
