<?php

declare(strict_types=1);

namespace Modules\Transparency\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Date;
use Modules\Transparency\Application\DTOs\ProposalAssemblyDTO;
use Modules\Transparency\Application\Services\AgendaProposalServiceInterface;
use Modules\Transparency\Http\Requests\StoreAgendaProposalRequest;

/**
 * «Proponer un punto para el orden del día»: a member suggests an item to the board. Who may (a
 * member, asked on every request), whether they are taken and the account's limits are decided by
 * the route's middleware; which assembly it is for, by the service, which the answer names.
 */
final class AgendaProposalController extends Controller
{
    public function store(StoreAgendaProposalRequest $request, AgendaProposalServiceInterface $proposals): RedirectResponse
    {
        $assembly = $proposals->submit(
            (string) $request->user()?->getAuthIdentifier(),
            (string) $request->validated('point'),
            (string) $request->validated('reason'),
        )->assembly;

        return redirect()
            ->route('transparency.index')
            ->with('success', $assembly instanceof ProposalAssemblyDTO
                ? __('transparency::messages.proposals.sent_for', [
                    'assembly' => $assembly->name,
                    'date' => Date::parse($assembly->day)->isoFormat('LL'),
                ])
                : __('transparency::messages.proposals.sent'));
    }
}
