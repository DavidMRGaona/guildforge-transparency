<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Transparency\Application\DTOs\DownloadableDocumentDTO;
use Modules\Transparency\Application\Services\RuleBookReaderInterface;
use Modules\Transparency\Http\Responses\PrivateDocumentDownload;
use Symfony\Component\HttpFoundation\Response;

/**
 * `/transparencia/normas/{version}/copia`, for association members only (EnsureAssociationMember runs
 * first, on every request): the PDF of a published version's certified or registered copy, handed
 * over by the site like the archive's documents. A draft, a version without a copy, one that does
 * not exist and a malformed id answer the very same 404.
 */
final class RuleVersionCopyController extends Controller
{
    public function __invoke(
        Request $request,
        string $version,
        RuleBookReaderInterface $rules,
        PrivateDocumentDownload $download,
    ): Response {
        $copy = $rules->copy($version);

        if (! $copy instanceof DownloadableDocumentDTO) {
            abort(404);
        }

        return $download->respond($request, $copy, 'Transparency rules copy could not be read from the private store', ['rule_version_id' => $copy->id]);
    }
}
