<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain;

use Modules\Transparency\Domain\Enums\PortalBlock;

/**
 * What the portal tells whoever is not a member about the rest: the names of two parts at most, and
 * whether there are others. Worked out from the settings alone, never from what the parts hold.
 */
final readonly class PartsForMembers
{
    private const int NAMED = 2;

    private const string ASSEMBLIES = 'assemblies';

    private const string PROPOSALS = 'proposals';

    /** What members come in for, named before the rest */
    private const array FIRST = [self::ASSEMBLIES, PortalBlock::Documents->value, PortalBlock::Board->value];

    /**
     * @param  list<string>  $named
     */
    private function __construct(
        public array $named,
        public bool $more,
    ) {}

    /**
     * The introduction is left out: it greets, it is not something to come in for.
     *
     * @param  list<PortalBlock>  $blocks  those for members, in the page's order
     */
    public static function of(array $blocks, bool $takesAgendaProposals): self
    {
        $names = array_map(self::name(...), array_filter($blocks, static fn (PortalBlock $block): bool => $block !== PortalBlock::Introduction));

        if ($takesAgendaProposals) {
            $names[] = self::PROPOSALS;
        }

        $names = array_values(array_unique([...array_intersect(self::FIRST, $names), ...$names]));

        return new self(array_slice($names, 0, self::NAMED), count($names) > self::NAMED);
    }

    /** The next assembly and the held ones are told as one */
    private static function name(PortalBlock $block): string
    {
        return match ($block) {
            PortalBlock::Assembly, PortalBlock::HeldAssemblies => self::ASSEMBLIES,
            default => $block->value,
        };
    }
}
