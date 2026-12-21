<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Controllers;

use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use App\Domain\PrivateFiles\Exceptions\PrivateFileUnavailableException;
use App\Http\Responses\PrivateFileResponder;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Modules\Transparency\Application\DTOs\DownloadableDocumentDTO;
use Modules\Transparency\Application\Services\PublishedDocumentsInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * `/transparencia/documentos/{document}`, for association members only (EnsureAssociationMember runs
 * first, on every request): the site reads the file from the core's private store and hands it over
 * itself, so the browser never gets an address of the store. A document that does not exist, a
 * draft and a malformed id answer the very same 404; a store that fails answers 503, never with the
 * reason.
 */
final class TransparencyDocumentDownloadController extends Controller
{
    public function __invoke(string $document, PublishedDocumentsInterface $documents, PrivateFileResponder $responder): StreamedResponse
    {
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

            abort(503);
        }
    }
}
