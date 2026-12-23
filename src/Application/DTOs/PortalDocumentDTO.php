<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * A published document as the portal lists it: what members see and where they download it. Never
 * the stored path or any address of the store.
 */
final readonly class PortalDocumentDTO
{
    public function __construct(
        public string $id,
        public string $title,
        /** Calendar day, `Y-m-d` */
        public string $date,
        public ?int $fiscalYear,
        public ?string $description,
        /** «PDF», «XLSX»… */
        public string $kind,
        public int $bytes,
        /** The site's own download route */
        public string $url,
        /**
         * Minutes only: pending, or approved on a calendar day (`Y-m-d`); null for other documents
         *
         * @var array{status: string, approvedOn: string|null}|null
         */
        public ?array $approval = null,
        /** The singular name of its type, where documents of several are listed together */
        public ?string $type = null,
    ) {}

    /**
     * @return array{id: string, title: string, date: string, fiscalYear: int|null, description: string|null, kind: string, bytes: int, url: string, approval: array{status: string, approvedOn: string|null}|null, type?: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'date' => $this->date,
            'fiscalYear' => $this->fiscalYear,
            'description' => $this->description,
            'kind' => $this->kind,
            'bytes' => $this->bytes,
            'url' => $this->url,
            'approval' => $this->approval,
            ...($this->type !== null ? ['type' => $this->type] : []),
        ];
    }
}
