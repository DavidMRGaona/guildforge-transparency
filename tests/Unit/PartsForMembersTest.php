<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Unit;

use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\PartsForMembers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PartsForMembersTest extends TestCase
{
    /**
     * @return iterable<string, array{list<PortalBlock>, bool, list<string>, bool}> what is for members, whether proposals are taken, what is named and whether there is more
     */
    public static function settings(): iterable
    {
        yield 'nothing' => [[], false, [], false];
        yield 'the introduction is no part' => [[PortalBlock::Introduction], false, [], false];
        yield 'one' => [[PortalBlock::Fees], false, ['fees'], false];
        yield 'one and the introduction' => [[PortalBlock::Introduction, PortalBlock::Fees], false, ['fees'], false];
        yield 'proposals alone' => [[], true, ['proposals'], false];
        yield 'the next assembly' => [[PortalBlock::Assembly], false, ['assemblies'], false];
        yield 'the held ones' => [[PortalBlock::HeldAssemblies], false, ['assemblies'], false];
        yield 'both kinds of assemblies are one name' => [[PortalBlock::Assembly, PortalBlock::HeldAssemblies], false, ['assemblies'], false];
        yield 'two' => [[PortalBlock::Board, PortalBlock::Documents], false, ['documents', 'board'], false];
        yield 'both assemblies and another' => [[PortalBlock::Assembly, PortalBlock::HeldAssemblies, PortalBlock::Statutes], false, ['assemblies', 'statutes'], false];
        yield 'three' => [[PortalBlock::Statutes, PortalBlock::Board, PortalBlock::Grants], false, ['board', 'statutes'], true];
        yield 'the rest in the order of the page' => [[PortalBlock::InternalRules, PortalBlock::MemberCount, PortalBlock::Requests], true, ['internal_rules', 'member_count'], true];
        yield 'proposals last' => [[PortalBlock::Requests], true, ['requests', 'proposals'], false];
        yield 'everything' => [PortalBlock::cases(), true, ['assemblies', 'documents'], true];
    }

    /**
     * @param  list<PortalBlock>  $blocks
     * @param  list<string>  $named
     */
    #[DataProvider('settings')]
    public function test_it_names_two_at_most_and_tells_whether_there_is_more(array $blocks, bool $proposals, array $named, bool $more): void
    {
        $parts = PartsForMembers::of($blocks, $proposals);

        $this->assertSame($named, $parts->named);
        $this->assertSame($more, $parts->more);
    }
}
