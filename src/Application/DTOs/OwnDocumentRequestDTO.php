<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * One of a member's own requests, as the portal shows it: never anybody else's, never an account id.
 */
final readonly class OwnDocumentRequestDTO
{
    public function __construct(
        public string $id,
        /** What is needed: a document or some information */
        public string $document,
        /** More details; null when none were given */
        public ?string $purpose,
        public string $status,
        public ?string $response,
        public string $createdAt,
        public string $createdOn,
        public ?string $closedAt,
        /** Display-zone day of the last change to it (asked or closed), `Y-m-d`; never sent with it */
        public ?string $updatedOn = null,
    ) {}

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'document' => $this->document,
            'purpose' => $this->purpose,
            'status' => $this->status,
            'response' => $this->response,
            'createdAt' => $this->createdAt,
            'createdOn' => $this->createdOn,
            'closedAt' => $this->closedAt,
        ];
    }
}
