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
        /** Display-zone day, `Y-m-d` */
        public string $createdOn,
        /** Display-zone day the board answered, `Y-m-d`; null while it is pending */
        public ?string $answeredOn,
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
            'createdOn' => $this->createdOn,
            'answeredOn' => $this->answeredOn,
        ];
    }
}
