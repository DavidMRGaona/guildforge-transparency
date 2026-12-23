<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Application\DTOs\OwnDocumentRequestDTO;
use Modules\Transparency\Application\DTOs\OwnListPageDTO;
use Modules\Transparency\Domain\Enums\RequestStatus;

/**
 * Requests to the board (LO 1/2002, arts. 14.2 and 21): members ask for a document that is not
 * published or for information about the association, and the board answers in writing. The portal
 * never sends files.
 */
interface DocumentRequestServiceInterface
{
    /**
     * Records a request and tells whoever manages the portal, after the commit and never while
     * somebody is impersonating. Texts are cleaned and cut to their limits.
     *
     * @param  string  $document  what is needed: a document or some information
     * @param  string|null  $purpose  more details, if any
     * @return string The new request's id
     */
    public function submit(string $userId, string $document, ?string $purpose): string;

    /**
     * Closes a pending request with a written answer and tells the member. False when it does not
     * exist or somebody closed it first; nothing changes then.
     *
     * @param  RequestStatus  $outcome  Granted or Rejected, never Pending
     */
    public function close(string $requestId, string $actorId, RequestStatus $outcome, string $response): bool;

    /**
     * A page of the member's own requests: the pending ones first, the last sent ahead, and then the
     * last answered. A page after the last one is the last one.
     *
     * @return OwnListPageDTO<OwnDocumentRequestDTO>
     */
    public function ownRequests(string $userId, int $page = 1): OwnListPageDTO;

    /** Whether the account has ever asked for anything, answered or not, member now or not */
    public function hasAsked(string $userId): bool;

    public function pendingCount(): int;
}
