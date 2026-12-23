<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\DTOs;

use Modules\Transparency\Domain\Enums\BoardPay;
use Modules\Transparency\Domain\Enums\PortalAudience;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\ValueObjects\AssociationDetails;
use Modules\Transparency\Domain\ValueObjects\Introduction;

/**
 * The whole settings form: a text left out is empty, a block listed neither as hidden nor as public
 * is for members, and proposals for the agenda and search engines are let in only when it says so.
 */
final readonly class PortalSettingsDTO
{
    /** Key of the switch that takes members' proposals for the agenda: off until the board turns it on */
    public const string TAKE_PROPOSALS = 'take_agenda_proposals';

    /** Key of the switch that lets search engines list the public pages: off until the board turns it on */
    public const string SEARCH_ENGINES = 'let_search_engines_in';

    /** @var list<PortalBlock> */
    public array $hidden;

    /** @var list<PortalBlock> */
    public array $public;

    /**
     * A block listed with an audience it does not admit is for members.
     *
     * @param  ?string  $foundedOn  calendar day, `Y-m-d`
     * @param  list<PortalBlock>  $hidden
     * @param  list<PortalBlock>  $public
     */
    public function __construct(
        public ?string $introduction = null,
        public ?string $foundedOn = null,
        public ?string $scope = null,
        public ?string $purposes = null,
        public ?BoardPay $boardPay = null,
        array $hidden = [],
        public bool $takesAgendaProposals = false,
        array $public = [],
        public bool $letsSearchEnginesIn = false,
    ) {
        $this->hidden = array_values(array_filter($hidden, static fn (PortalBlock $block): bool => $block->admits(PortalAudience::Hidden)));
        $this->public = array_values(array_filter($public, static fn (PortalBlock $block): bool => $block->admits(PortalAudience::Public)));
    }

    /**
     * From the module's settings or the form, which name them alike. A block is hidden only by a
     * clear no and public only by a clear `public`, and the switches are on only after a clear yes;
     * a text that cannot be read is empty.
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
            hidden: self::blocksFor(PortalAudience::Hidden, $settings),
            takesAgendaProposals: ($settings[self::TAKE_PROPOSALS] ?? null) === true,
            public: self::blocksFor(PortalAudience::Public, $settings),
            letsSearchEnginesIn: ($settings[self::SEARCH_ENGINES] ?? null) === true,
        );
    }

    public function audienceOf(PortalBlock $block): PortalAudience
    {
        return match (true) {
            in_array($block, $this->hidden, true) => PortalAudience::Hidden,
            in_array($block, $this->public, true) => PortalAudience::Public,
            default => PortalAudience::Members,
        };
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
            $settings[$block->settingKey()] = $this->audienceOf($block)->toSetting();
        }

        return [
            ...$settings,
            self::TAKE_PROPOSALS => $this->takesAgendaProposals,
            self::SEARCH_ENGINES => $this->letsSearchEnginesIn,
            Introduction::KEY => Introduction::fromInput($this->introduction)->text,
            ...AssociationDetails::fromInput($this->foundedOn, $this->scope, $this->purposes, $this->boardPay)->toSettings(),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $settings
     * @return list<PortalBlock>
     */
    private static function blocksFor(PortalAudience $audience, array $settings): array
    {
        return array_values(array_filter(
            PortalBlock::cases(),
            static fn (PortalBlock $block): bool => $block->audienceIn($settings) === $audience,
        ));
    }
}
