<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use Modules\Transparency\Domain\Enums\BoardPay;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\ValueObjects\AssociationDetails;
use Modules\Transparency\Domain\ValueObjects\Introduction;

/**
 * The whole settings form: a text left out is empty, a block not listed as hidden is shown, and
 * proposals for the agenda are taken only when it says so.
 */
final readonly class PortalSettingsDTO
{
    /** Key of the switch that takes members' proposals for the agenda: off until the board turns it on */
    public const string TAKE_PROPOSALS = 'take_agenda_proposals';

    /**
     * @param  ?string  $foundedOn  calendar day, `Y-m-d`
     * @param  list<PortalBlock>  $hidden
     */
    public function __construct(
        public ?string $introduction = null,
        public ?string $foundedOn = null,
        public ?string $scope = null,
        public ?string $purposes = null,
        public ?BoardPay $boardPay = null,
        public array $hidden = [],
        public bool $takesAgendaProposals = false,
    ) {}

    /**
     * From the module's settings or the form, which name them alike. A block is hidden only by a
     * clear no, and proposals are taken only after a clear yes; a text that cannot be read is empty.
     *
     * @param  array<array-key, mixed>  $settings
     */
    public static function fromSettings(array $settings): self
    {
        $introduction = $settings[Introduction::KEY] ?? null;
        $association = AssociationDetails::fromSettings($settings);

        return new self(
            introduction: Introduction::fromInput(is_string($introduction) ? $introduction : null)->text,
            foundedOn: $association->foundedOn,
            scope: $association->scope,
            purposes: $association->purposes,
            boardPay: $association->boardPay,
            hidden: array_values(array_filter(
                PortalBlock::cases(),
                static fn (PortalBlock $block): bool => ($settings[$block->settingKey()] ?? null) === false,
            )),
            takesAgendaProposals: ($settings[self::TAKE_PROPOSALS] ?? null) === true,
        );
    }

    /**
     * Every setting by its key, texts as their value objects keep them, so two of them can be
     * compared key by key.
     *
     * @return array<string, bool|string|null>
     */
    public function toSettings(): array
    {
        $settings = [];

        foreach (PortalBlock::cases() as $block) {
            $settings[$block->settingKey()] = ! in_array($block, $this->hidden, true);
        }

        return [
            ...$settings,
            self::TAKE_PROPOSALS => $this->takesAgendaProposals,
            Introduction::KEY => Introduction::fromInput($this->introduction)->text,
            ...AssociationDetails::fromInput($this->foundedOn, $this->scope, $this->purposes, $this->boardPay)->toSettings(),
        ];
    }
}
