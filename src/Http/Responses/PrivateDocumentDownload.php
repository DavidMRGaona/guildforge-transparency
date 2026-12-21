<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Responses;

use App\Application\Seo\DTOs\SeoPageDTO;
use App\Application\Seo\Services\SeoMetadataFactoryInterface;
use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use App\Domain\PrivateFiles\Exceptions\PrivateFileUnavailableException;
use App\Http\Responses\PrivateFileResponder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Modules\Transparency\Application\DTOs\DownloadableDocumentDTO;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hands a private file of the portal over to a member: the site reads it from the core's private
 * store, so the browser never gets an address of the store. A store that fails answers 503 with a
 * page of the module saying the document is not available now, never with the reason. Shared by the
 * archive's documents and the copies of the rules; who may read is decided before.
 */
final readonly class PrivateDocumentDownload
{
    public function __construct(
        private PrivateFileResponder $responder,
        private SeoMetadataFactoryInterface $seo,
    ) {}

    /**
     * @param  string  $failure  the log line when the store fails
     * @param  array<string, string>  $context  what identifies the record in that line
     */
    public function respond(Request $request, DownloadableDocumentDTO $document, string $failure, array $context): Response
    {
        try {
            return $this->responder->respond($document->filePath, $document->kind, $document->title);
        } catch (PrivateFileRefusedException|PrivateFileUnavailableException $exception) {
            // Never the message: it may name the store's address
            Log::warning($failure, [...$context, 'exception' => $exception::class]);

            return Inertia::render('Transparency/DocumentUnavailable', [
                'seo' => $this->seo->forPage(new SeoPageDTO(
                    title: __('transparency::messages.documents.unavailable.title'),
                    noindex: true,
                ))->toArray(),
            ])->toResponse($request)->setStatusCode(503);
        }
    }
}
