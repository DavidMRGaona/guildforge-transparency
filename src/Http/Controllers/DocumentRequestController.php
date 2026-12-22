<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Modules\Transparency\Application\Services\DocumentRequestServiceInterface;
use Modules\Transparency\Http\Requests\StoreDocumentRequestRequest;

/**
 * «Preguntar a la junta»: a member asks the board for a document that is not published or for
 * information about the association. Who may
 * (a member, asked on every request) and the account's limits are decided by the route's middleware.
 */
final class DocumentRequestController extends Controller
{
    public function store(StoreDocumentRequestRequest $request, DocumentRequestServiceInterface $requests): RedirectResponse
    {
        $details = $request->validated('purpose');

        $requests->submit(
            (string) $request->user()?->getAuthIdentifier(),
            (string) $request->validated('document'),
            is_string($details) ? $details : null,
        );

        return redirect()
            ->route('transparency.index')
            ->with('success', __('transparency::messages.requests.sent'));
    }
}
