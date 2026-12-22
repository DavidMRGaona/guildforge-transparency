<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Application\DTOs\OwnDocumentRequestDTO;
use Modules\Transparency\Domain\Enums\RequestStatus;

/**
 * Requests for documentation (LO 1/2002, art. 14.2): members ask the board for a document that is
 * not published, and the board answers in writing. The portal never sends files.
 */
interface DocumentRequestServiceInterface
{
    /**
     * Records a request and tells whoever manages the portal, after the commit and never while
     * somebody is impersonating. Texts are cleaned and cut to their limits.
     *
     * @return string The new request's id
     */
    public function submit(string $userId, string $document, string $purpose): string;

    /**
     * Closes a pending request with a written answer and tells the member. False when it does not
     * exist or somebody closed it first; nothing changes then.
     *
     * @param  RequestStatus  $outcome  Granted or Rejected, never Pending
     */
    public function close(string $requestId, string $actorId, RequestStatus $outcome, string $response): bool;

    /**
     * The member's own requests, newest first.
     *
     * @return list<OwnDocumentRequestDTO>
     */
    public function ownRequests(string $userId): array;

    /** Whether the account has ever asked for a document, answered or not, member now or not */
    public function hasAsked(string $userId): bool;

    public function pendingCount(): int;
}
