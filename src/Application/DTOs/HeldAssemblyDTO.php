<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * An assembly already held as the portal shows it: the instant in the display zone (ISO 8601 with
 * its offset), where it was held, its agenda, its notice only while that document is published and
 * its published minutes, oldest first. With none published it holds no minutes, whether there is a
 * draft or not. The link it was attended through is never part of it.
 */
final readonly class HeldAssemblyDTO
{
    /**
     * @param  list<string>  $agenda
     * @param  array{title: string, url: string}|null  $notice
     * @param  list<PortalMinutesDTO>  $minutes
     */
    public function __construct(
        public string $id,
        public string $kind,
        public string $title,
        public string $heldAt,
        /** Its year in the display zone; the portal groups the earlier ones by it */
        public int $year,
        /** «En línea» when it was held online only; null when nothing can be told */
        public ?string $place,
        public array $agenda,
        public ?array $notice,
        public array $minutes,
        /** Display-zone day of the last change to what members see of it, `Y-m-d`; never sent with it */
        public ?string $updatedOn = null,
    ) {}

    /**
     * @return array{id: string, kind: string, title: string, heldAt: string, place: string|null, agenda: list<string>, notice: array{title: string, url: string}|null, minutes: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'title' => $this->title,
            'heldAt' => $this->heldAt,
            'place' => $this->place,
            'agenda' => $this->agenda,
            'notice' => $this->notice,
            'minutes' => array_map(static fn (PortalMinutesDTO $minutes): array => $minutes->toArray(), $this->minutes),
        ];
    }
}
