<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

/**
 * A position of the board as the portal shows it: the written name (never the account's), the day
 * it started (`Y-m-d`) and the profile address only when the person looking may see that profile.
 */
final readonly class BoardEntryDTO
{
    public function __construct(
        public string $position,
        public string $name,
        public string $startsOn,
        public ?string $profileUrl,
        /** Display-zone day of the last change to what members see of it, `Y-m-d`; never sent with it */
        public ?string $updatedOn = null,
    ) {}

    /**
     * @return array{position: string, name: string, startsOn: string, profileUrl: string|null}
     */
    public function toArray(): array
    {
        return [
            'position' => $this->position,
            'name' => $this->name,
            'startsOn' => $this->startsOn,
            'profileUrl' => $this->profileUrl,
        ];
    }
}
