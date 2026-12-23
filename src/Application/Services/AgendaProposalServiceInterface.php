<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Application\DTOs\NextProposalAssemblyDTO;
use Modules\Transparency\Application\DTOs\OwnAgendaProposalDTO;
use Modules\Transparency\Application\DTOs\OwnListPageDTO;
use Modules\Transparency\Domain\Enums\ProposalStatus;

/**
 * Items members propose to the board for an agenda. A suggestion: it stands in for no procedure of
 * the statutes, and accepting it changes no agenda. Whether they are taken now is the settings'
 * (PortalSettingsInterface::takesAgendaProposals()), asked before calling this.
 */
interface AgendaProposalServiceInterface
{
    /**
     * The next assembly called and not started yet, whether or not it still takes proposals; null
     * with none, or while the board hides «Próxima asamblea»: members are told of no assembly the
     * portal does not show.
     */
    public function nextAssembly(): ?NextProposalAssemblyDTO;

    /**
     * Records a proposal and tells whoever manages the portal, after the commit and never while
     * somebody is impersonating. Texts are cleaned and cut to their limits. Which assembly it is for
     * is decided here: the next one while it takes them, otherwise none in particular.
     */
    public function submit(string $userId, string $point, string $reason): OwnAgendaProposalDTO;

    /**
     * Closes a pending proposal with a written answer and tells its author. False when it does not
     * exist or somebody closed it first; nothing changes then.
     *
     * @param  ProposalStatus  $outcome  Accepted or Rejected, never Pending
     */
    public function close(string $proposalId, string $actorId, ProposalStatus $outcome, string $response): bool;

    /**
     * A page of the member's own proposals: the pending ones first, the last sent ahead, and then
     * the last answered. A page after the last one is the last one.
     *
     * @return OwnListPageDTO<OwnAgendaProposalDTO>
     */
    public function ownProposals(string $userId, int $page = 1): OwnListPageDTO;

    /** Whether the account has ever proposed something, answered or not, member now or not */
    public function hasProposed(string $userId): bool;

    public function pendingCount(): int;
}
