<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature\Legal;

use App\Application\Legal\Services\PrivacyPolicyAssemblerInterface;
use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Application\Services\UserServiceInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\PortalAudience;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Enums\RuleVersionRefusal;
use Modules\Transparency\Domain\Exceptions\RuleVersionRefusedException;
use Modules\Transparency\Filament\Resources\DocumentTypeResource;
use Modules\Transparency\Filament\Resources\GrantResource;
use Modules\Transparency\Filament\Resources\GrantResource\Pages\ListGrants;
use Modules\Transparency\Filament\Resources\RuleVersionResource;
use Modules\Transparency\Filament\Resources\RuleVersionResource\Pages\ListRuleVersions;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource;
use Modules\Transparency\Filament\Resources\TransparencyDocumentResource\Pages\ListTransparencyDocuments;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\RuleVersionModel;
use Modules\Transparency\Infrastructure\PersonalData\AgendaProposalsPersonalDataSource;
use Modules\Transparency\Infrastructure\PersonalData\BoardNames;
use Modules\Transparency\Infrastructure\PersonalData\BoardPositionsPersonalDataSource;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use Modules\Transparency\Tests\Support\CreatesGrants;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Modules\Transparency\Tests\Support\SuggestsAgendaItems;
use Tests\Support\Legal\PrivacyPolicyPiecesTestCase;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Privacy\FakeRetentionPolicy;

/**
 * What the privacy policy says of the transparency portal (transparency#81), against what the module does.
 */
final class PrivacyPolicyPiecesTest extends PrivacyPolicyPiecesTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesBoardMembers;
    use CreatesGrants;
    use CreatesRuleVersions;
    use CreatesTransparencyDocuments;
    use InteractsWithModulePanel;
    use SuggestsAgendaItems;

    protected ?string $moduleName = 'transparency';

    public function test_the_policy_is_written_with_the_text_of_the_module(): void
    {
        $policy = $this->app->make(PrivacyPolicyAssemblerInterface::class)->assemble();

        $this->assertContains('transparency', $policy->ownTextModules);
        $this->assertNotContains('transparency', $policy->reserveModules);
        $this->assertNotContains('transparency', array_map(static fn ($gap): string => $gap->module, $policy->gaps));

        foreach (['<h3>Portal de transparencia</h3>', 'que pueden ver el nombre y el cargo de quienes forman la junta', '<strong>Junta directiva:</strong>', 'arts. 14.2 y 21.b de la Ley Orgánica 1/2002', 'el portal enlaza su perfil a quien pueda verlo', 'Los socios, que pueden ver los documentos del portal de transparencia', '<strong>Documentos y subvenciones del portal de transparencia:</strong>'] as $said) {
            $this->assertStringContainsString($said, $policy->html);
        }
    }

    /**
     * «Las actas y los demás documentos solo los ven los socios, salvo los estatutos y las normas…»
     */
    public function test_only_the_parts_the_policy_names_may_be_public(): void
    {
        $pieces = $this->policyPieces();
        $said = $pieces->uses[0]->data;
        $this->assertStringContainsString('Las solicitudes y las propuestas nunca son públicas.', $said);
        $this->assertStringContainsString('Los documentos, como las actas, pueden nombrar a personas y solo los ven los socios, salvo los estatutos y las normas de régimen interno, que la asociación puede hacer públicos.', $said);
        $this->assertStringContainsString('El organismo y la finalidad de las subvenciones que recibe la asociación pueden nombrar a personas. Los ven los socios o cualquiera, según decida la asociación, que también puede no mostrarlos.', $said);
        $this->assertSame('Los socios, que pueden ver los documentos del portal de transparencia, como las actas, y las subvenciones que recibe la asociación. Cualquier persona puede ver también las subvenciones, los estatutos y las normas de régimen interno si la asociación lo decide. Todos ellos pueden nombrar a personas.', $pieces->recipients[1]->text);

        foreach ([PortalBlock::Requests, PortalBlock::Documents, PortalBlock::Assembly, PortalBlock::HeldAssemblies] as $block) {
            $this->assertFalse($block->admits(PortalAudience::Public), $block->value);
        }
        foreach ([PortalBlock::Board, PortalBlock::Grants, ...array_map(PortalBlock::ofRules(...), RuleKind::cases())] as $block) {
            $this->assertTrue($block->admits(PortalAudience::Public), $block->value);
        }
        foreach ([PortalBlock::Board, PortalBlock::Grants] as $block) {
            $this->assertTrue($block->admits(PortalAudience::Hidden), $block->value);
        }
    }

    /**
     * Nobody's account takes a word from them: whoever keeps the portal does
     */
    public function test_an_erased_account_does_not_change_what_a_grant_says(): void
    {
        $pieces = $this->policyPieces()->uses[0];
        $this->assertStringContainsString('en dar cuenta de las subvenciones que recibe', $pieces->legalBasis);
        $this->assertStringContainsString('se conservan como historial. Borrar una cuenta no cambia lo que dicen.', $pieces->retention);

        $account = UserModel::factory()->create(['display_name' => 'Ana Escrita']);
        $grant = $this->grant('Fundación Ana Escrita', 2026, 1000, ['purpose' => 'Beca de Ana Escrita']);

        $this->app->make(UserServiceInterface::class)->anonymize((string) $account->id);

        $this->assertSame(['Fundación Ana Escrita', 'Beca de Ana Escrita'], [$grant->refresh()->grantor, $grant->purpose]);
    }

    /**
     * «Quien gestiona el portal ve además […] las subvenciones que no se muestran, también las que ya no
     * constan como concedidas», and both stay until somebody deletes them
     */
    public function test_a_grant_out_of_the_portal_is_still_seen_by_whoever_keeps_it_until_it_is_deleted(): void
    {
        $this->assertStringContainsString('Quien gestiona el portal ve además los borradores y las subvenciones que no se muestran, también las que ya no constan como concedidas.', $this->policyPieces()->uses[0]->data);
        $this->assertSaysItStaysUntilDeleted();

        $this->registerOnAdminPanel([GrantResource::class]);
        $shown = $this->grant('Fundacion Ana Escrita', 2026, 1000);
        $withdrawn = $this->grant('Fundacion Berto Escrito', 2026, 1000);
        $withdrawn->forceFill(['source_module' => 'treasury', 'source_grant_id' => 'g-1', 'source_withdrawn_at' => now()])->save();
        [$member, $keeper] = [$this->member(), $this->panelAccountWith([TransparencyPermissions::MANAGE])];

        $this->actingAs($member)->get('/transparencia')->assertOk()->assertSee('Ana Escrita')->assertDontSee('Berto Escrito');
        config(['modules.settings.transparency.'.PortalBlock::Grants->settingKey() => false]);
        $this->get('/transparencia')->assertOk()->assertDontSee('Ana Escrita');

        $list = Livewire::actingAs($keeper)->test(ListGrants::class)->assertCanSeeTableRecords([$shown, $withdrawn]);
        foreach ([$shown, $withdrawn] as $grant) {
            $list->callAction(TestAction::make(DeleteAction::class)->table($grant), ['confirmation' => true])->assertHasNoActionErrors();
            $this->assertModelMissing($grant);
        }
    }

    /**
     * «Quien gestiona el portal ve además los borradores», which stay until somebody deletes them, as a
     * document of the portal does
     */
    public function test_a_draft_is_only_seen_by_whoever_keeps_the_portal_until_it_is_deleted(): void
    {
        $this->assertSaysItStaysUntilDeleted();

        $this->registerOnAdminPanel([DocumentTypeResource::class, TransparencyDocumentResource::class, RuleVersionResource::class]);
        $published = $this->document(['title' => 'Acta de Ana Escrita']);
        $draft = $this->document(['title' => 'Acta de Berto Escrito', 'status' => DocumentStatus::Draft->value]);
        $this->inForce(RuleKind::Statutes, '2025-01-10');
        $rules = RuleVersionModel::query()->findOrFail($this->draft(RuleKind::Statutes, name: 'Estatutos de Berto Escrito'));
        [$member, $keeper] = [$this->member(), $this->panelAccountWith([TransparencyPermissions::MANAGE])];

        $this->actingAs($member)->get('/transparencia')->assertOk()->assertSee('Acta de Ana Escrita')->assertDontSee('Berto Escrito');
        $this->get('/transparencia/estatutos')->assertOk()->assertDontSee('Berto Escrito');

        $documents = Livewire::actingAs($keeper)->test(ListTransparencyDocuments::class)->assertCanSeeTableRecords([$published, $draft]);
        $versions = Livewire::actingAs($keeper)->test(ListRuleVersions::class)->assertCanSeeTableRecords([$rules]);
        foreach ([[$documents, $published], [$documents, $draft], [$versions, $rules]] as [$list, $record]) {
            $list->callAction(TestAction::make(DeleteAction::class)->table($record), ['confirmation' => true])->assertHasNoActionErrors();
            $this->assertModelMissing($record);
        }
    }

    /**
     * «Los estatutos y las normas que han estado en vigor se conservan como historial»: nobody deletes them
     */
    public function test_rules_that_were_in_force_are_kept_as_the_policy_says(): void
    {
        $this->assertSaysItStaysUntilDeleted();

        $keeper = $this->panelAccountWith([TransparencyPermissions::MANAGE]);
        foreach (RuleKind::cases() as $kind) {
            foreach ([$this->repealed($kind, '2005-03-01', '2020-06-01'), $this->inForce($kind, '2025-01-10')] as $id) {
                $version = RuleVersionModel::query()->findOrFail($id);
                $this->assertFalse($keeper->can('delete', $version), $version->status->value);

                try {
                    $this->app->make(RuleVersionServiceInterface::class)->delete($id);
                    $this->fail('It was deleted: '.$version->status->value);
                } catch (RuleVersionRefusedException $exception) {
                    $this->assertSame(RuleVersionRefusal::NotDeletable, $exception->reason);
                }

                $this->assertModelExists($version);
            }
        }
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

    /**
     * «salvo que la asociación haya desactivado ese plazo», in both places that say it
     */
    public function test_the_name_stays_while_the_period_is_switched_off_as_the_policy_says(): void
    {
        $pieces = $this->policyPieces();
        $this->assertStringContainsString('salvo que la asociación haya desactivado ese plazo.', $pieces->uses[0]->retention);
        $this->assertStringContainsString('salvo que la asociación haya desactivado ese plazo.', $pieces->retention[0]->text);

        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::FormerMembers));
        $account = UserModel::factory()->create();
        $over = $this->boardMember('Vocalía', 'Ana Escrita', ['user_id' => $account->id, 'starts_on' => '2001-01-10', 'ends_on' => '2002-01-09']);

        $this->app->make(BoardPositionsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forAccount((string) $account->id));
        $this->app->make(BoardNames::class)->eraseExpired();

        $this->assertSame(['Ana Escrita', null], [$over->refresh()->display_name, $over->user_id]);
    }

    /**
     * In both places that say it
     */
    private function assertSaysItStaysUntilDeleted(): void
    {
        $pieces = $this->policyPieces();
        $this->assertStringContainsString('Los documentos y las subvenciones, hasta que la asociación los borra, también los que están en borrador o ya no se ven en el portal. Los estatutos y las normas que han estado en vigor se conservan como historial.', $pieces->uses[0]->retention);
        $this->assertSame('<strong>Documentos y subvenciones del portal de transparencia:</strong> Hasta que la asociación los borra. Los estatutos y las normas que han estado en vigor se conservan como historial.', $pieces->retention[2]->text);
        $this->assertSame(3, $pieces->retention[2]->order);
    }
}
