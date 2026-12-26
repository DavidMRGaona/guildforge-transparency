<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Legal;

use App\Application\Legal\Services\PrivacyPolicyAssemblerInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\Transparency\Domain\Enums\PortalAudience;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Infrastructure\PersonalData\AgendaProposalsPersonalDataSource;
use Modules\Transparency\Infrastructure\PersonalData\BoardNames;
use Modules\Transparency\Infrastructure\PersonalData\BoardPositionsPersonalDataSource;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use Modules\Transparency\Tests\Support\SuggestsAgendaItems;
use Tests\Support\Legal\PrivacyPolicyPiecesTestCase;

/**
 * What the privacy policy says of the transparency portal (transparency#81), against what the module does.
 */
final class PrivacyPolicyPiecesTest extends PrivacyPolicyPiecesTestCase
{
    use CreatesBoardMembers;
    use SuggestsAgendaItems;

    protected ?string $moduleName = 'transparency';

    public function test_the_policy_is_written_with_the_text_of_the_module(): void
    {
        $policy = $this->app->make(PrivacyPolicyAssemblerInterface::class)->assemble();

        $this->assertContains('transparency', $policy->ownTextModules);
        $this->assertNotContains('transparency', $policy->reserveModules);
        $this->assertNotContains('transparency', array_map(static fn ($gap): string => $gap->module, $policy->gaps));

        foreach (['<h3>Portal de transparencia</h3>', 'que pueden ver el nombre y el cargo de quienes forman la junta', '<strong>Junta directiva:</strong>', 'arts. 14.2 y 21.b de la Ley Orgánica 1/2002', 'el portal enlaza su perfil a quien pueda verlo'] as $said) {
            $this->assertStringContainsString($said, $policy->html);
        }
    }

    /**
     * «Las actas y los demás documentos solo los ven los socios, salvo los estatutos y las normas…»
     */
    public function test_only_the_parts_the_policy_names_may_be_public(): void
    {
        $said = $this->policyPieces()->uses[0]->data;
        $this->assertStringContainsString('Las solicitudes y las propuestas nunca son públicas.', $said);
        $this->assertStringContainsString('Los documentos, como las actas, pueden nombrar a personas y solo los ven los socios, salvo los estatutos y las normas de régimen interno, que la asociación puede hacer públicos.', $said);

        foreach ([PortalBlock::Requests, PortalBlock::Documents, PortalBlock::Assembly, PortalBlock::HeldAssemblies] as $block) {
            $this->assertFalse($block->admits(PortalAudience::Public), $block->value);
        }
        foreach ([PortalBlock::Board, ...array_map(PortalBlock::ofRules(...), RuleKind::cases())] as $block) {
            $this->assertTrue($block->admits(PortalAudience::Public), $block->value);
        }
        $this->assertTrue(PortalBlock::Board->admits(PortalAudience::Hidden));
    }

    /**
     * What is of the person goes with the account, and what they answered stays without them
     */
    public function test_an_erased_account_leaves_what_the_policy_says(): void
    {
        $said = $this->policyPieces()->uses[0]->retention;
        $this->assertStringContainsString('Las solicitudes y las propuestas, con su respuesta, mientras exista la cuenta de quien las hizo.', $said);
        $this->assertStringContainsString('Si se anonimiza la cuenta de quien las respondió, se quedan sin decir quién fue.', $said);

        $board = UserModel::factory()->create();
        $own = $this->proposal($board);
        $answered = $this->proposal(UserModel::factory()->create());
        $answered->forceFill(['closed_by' => $board->id])->save();

        $this->app->make(AgendaProposalsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forAccount((string) $board->id));

        $this->assertModelMissing($own);
        $this->assertNull($answered->refresh()->closed_by);
    }

    /**
     * «se borra cuando pasa el plazo de los socios desde que lo dejó. Quedan el cargo y las fechas»
     */
    public function test_the_name_of_a_position_goes_when_the_policy_says(): void
    {
        $said = $this->policyPieces()->uses[0]->retention;
        $this->assertStringContainsString('El nombre de quien tuvo un cargo se guarda como historial de la junta. Si el cargo está ligado a una cuenta y esta se anonimiza, el nombre se borra cuando pasa el plazo de los socios desde que lo dejó', $said);
        $this->assertStringContainsString('Quedan el cargo y las fechas.', $said);

        $account = UserModel::factory()->create();
        $over = $this->boardMember('Vocalía', 'Ana Escrita', ['user_id' => $account->id, 'starts_on' => '2001-01-10', 'ends_on' => '2002-01-09']);
        $held = $this->boardMember('Presidencia', 'Ana Escrita', ['user_id' => $account->id]);
        $unlinked = $this->boardMember('Tesorería', 'Berto Escrito', ['starts_on' => '2001-01-10', 'ends_on' => '2002-01-09']);

        $this->app->make(BoardPositionsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forAccount((string) $account->id));
        $this->app->make(BoardNames::class)->eraseExpired();

        $over->refresh();
        $this->assertSame([null, 'Vocalía', '2002-01-09'], [$over->display_name, $over->position, $over->ends_on?->format('Y-m-d')]);
        $this->assertSame(['Ana Escrita', null], [$held->refresh()->display_name, $held->user_id]);
        $this->assertSame('Berto Escrito', $unlinked->refresh()->display_name);
    }
}
