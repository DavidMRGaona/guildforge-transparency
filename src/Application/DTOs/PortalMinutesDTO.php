<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * Published minutes under the assembly they record: what they are, where they stand and where a
 * member downloads them. Never the stored path or any address of the store.
 */
final readonly class PortalMinutesDTO
{
    /**
     * @param  array{status: string, approvedOn: string|null}|null  $approval  pending, or approved on a calendar day (`Y-m-d`)
     */
    public function __construct(
        public string $id,
        public string $title,
        /** «PDF», «XLSX»… */
        public string $kind,
        public int $bytes,
        /** The site's own download route */
        public string $url,
        public ?array $approval,
    ) {}

    /**
     * @return array{id: string, title: string, kind: string, bytes: int, url: string, approval: array{status: string, approvedOn: string|null}|null}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'kind' => $this->kind,
            'bytes' => $this->bytes,
            'url' => $this->url,
            'approval' => $this->approval,
        ];
    }
}
