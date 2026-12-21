<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Modules\Transparency\Application\Services\DocumentRequestServiceInterface;
use Modules\Transparency\Http\Requests\StoreDocumentRequestRequest;

/**
 * «Pedir documentación»: a member asks the board for a document that is not published. Who may
 * (a member, asked on every request) and the account's limits are decided by the route's middleware.
 */
final class DocumentRequestController extends Controller
{
    public function store(StoreDocumentRequestRequest $request, DocumentRequestServiceInterface $requests): RedirectResponse
    {
        $requests->submit(
            (string) $request->user()?->getAuthIdentifier(),
            (string) $request->validated('document'),
            (string) $request->validated('purpose'),
        );

        return redirect()
            ->route('transparency.index')
            ->with('success', __('transparency::messages.requests.sent'));
    }
}
