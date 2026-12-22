<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Feature;

use App\Application\Services\SettingsServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Modules\Transparency\Application\DTOs\PortalSettingsDTO;
use Modules\Transparency\Application\Services\DocumentRequestServiceInterface;
use Modules\Transparency\Application\Services\DocumentServiceInterface;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Application\Services\RuleVersionServiceInterface;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;
use Modules\Transparency\Domain\Enums\RequestStatus;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Tests\Support\ActsWithTransparencyAccounts;
use Modules\Transparency\Tests\Support\CreatesAssemblies;
use Modules\Transparency\Tests\Support\CreatesBoardMembers;
use Modules\Transparency\Tests\Support\CreatesGrants;
use Modules\Transparency\Tests\Support\CreatesRuleVersions;
use Modules\Transparency\Tests\Support\CreatesTransparencyDocuments;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\PrivateFiles\PrivateFileFixtures;

/**
 * «Actualizado el …» of each block of `/transparencia`: the display-zone day of the last change to
 * what the member sees in it. Drafts, and what only the panel shows, never move it.
 */
final class BlockUpdatesTest extends ModuleTestCase
{
    use ActsWithTransparencyAccounts;
    use CreatesAssemblies;
    use CreatesBoardMembers;
    use CreatesGrants;
    use CreatesRuleVersions;
    use CreatesTransparencyDocuments;
    use PrivateFileFixtures;

    protected ?string $moduleName = 'transparency';

    protected bool $autoEnableModule = true;

    private UserModel $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->on('2027-01-10');
        $this->member = $this->member();
    }

    protected function tearDown(): void
    {
        $this->removePrivateFileFixtures();

        parent::tearDown();
    }

    public function test_an_empty_portal_has_no_dates(): void
    {
        $this->assertSame([], $this->updates());
    }

    public function test_the_day_is_the_display_zones(): void
    {
        // 23:30 UTC on the 10th is 00:30 on the 11th in Madrid
        $this->travelTo(Carbon::parse('2027-01-10 23:30:00', 'UTC'));
        $this->document();

        $this->assertSame('2027-01-11', $this->updates()['documents']);
    }

    public function test_a_draft_document_never_moves_the_date_until_it_is_published(): void
    {
        $this->document();
        $this->on('2027-02-01');
        $draft = $this->document(['title' => 'Borrador', 'status' => DocumentStatus::Draft->value]);
        $this->assertSame('2027-01-10', $this->updates()['documents']);

        $this->on('2027-02-05');
        $draft->update(['title' => 'Otro borrador']);
        $this->assertSame('2027-01-10', $this->updates()['documents']);

        $this->on('2027-02-10');
        $draft->update(['status' => DocumentStatus::Published->value]);
        $this->assertSame('2027-02-10', $this->updates()['documents']);
    }

    public function test_what_only_the_panel_shows_of_a_document_does_not_move_the_date(): void
    {
        $minutes = $this->document();
        $assembly = $this->assembly(['status' => 'held', 'held_at' => '2026-03-15 18:00:00']);
        $this->on('2027-02-01');

        // The list of documents does not say which assembly the minutes record, and saving as it was changes nothing
        $minutes->update(['assembly_id' => $assembly->id]);
        $minutes->update(['title' => $minutes->title, 'document_date' => '2026-03-15']);

        $this->assertSame('2027-01-10', $this->updates()['documents']);
    }

    public function test_approving_minutes_and_withdrawing_the_approval_move_the_date(): void
    {
        $minutes = $this->document();

        $this->on('2027-02-01');
        app(DocumentServiceInterface::class)->approve($minutes->id, '2027-02-01', null);
        $this->assertSame('2027-02-01', $this->updates()['documents']);

        $this->on('2027-02-03');
        app(DocumentServiceInterface::class)->withdrawApproval($minutes->id);
        $this->assertSame('2027-02-03', $this->updates()['documents']);
    }

    public function test_the_rules_follow_the_versions_in_force_and_proposed_only(): void
    {
        $this->inForce(RuleKind::Statutes, '2020-05-01');
        $this->on('2027-02-01');
        $draft = $this->draft(RuleKind::InternalRules);
        $this->repealed(RuleKind::InternalRules, '2010-01-01', '2015-01-01');
        $this->assertSame('2027-01-10', $this->updates()['rules']);

        $this->on('2027-02-05');
        app(RuleVersionServiceInterface::class)->propose($draft, new DateTimeImmutable('2027-03-01'));
        $this->assertSame('2027-02-05', $this->updates()['rules']);
    }

    public function test_the_board_follows_the_positions_in_force(): void
    {
        $president = $this->boardMember('Presidencia', 'Ana Ejemplo');
        // Written now, shown from the 1st of March on
        $this->boardMember('Tesorería', 'Luis Ejemplo', ['starts_on' => '2027-03-01']);
        $this->boardMember('Vocalía', 'Eva Ejemplo', ['ends_on' => '2026-01-01']);
        $this->assertSame('2027-01-10', $this->updates()['board']);

        // Planning when a position ends and linking an account are the panel's
        $this->on('2027-02-01');
        $president->update(['ends_on' => '2027-12-31', 'user_id' => UserModel::factory()->create()->id]);
        $this->assertSame('2027-01-10', $this->updates()['board']);

        $this->on('2027-03-05');
        $this->assertSame('2027-03-01', $this->updates()['board']);

        $this->on('2027-03-08');
        $president->update(['display_name' => 'Ana de Ejemplo']);
        $this->assertSame('2027-03-08', $this->updates()['board']);
    }

    /**
     * Who makes up the board is what a member comes to look at, so a position that ends counts:
     * from the day after its last one, the first without it.
     */
    public function test_a_position_that_ends_moves_the_board_the_day_after(): void
    {
        $this->boardMember('Presidencia', 'Ana Ejemplo');
        $treasurer = $this->boardMember('Tesorería', 'Luis Ejemplo');

        $this->on('2027-02-01');
        $treasurer->update(['ends_on' => '2027-02-10']);

        $this->on('2027-02-10');
        $this->assertSame('2027-01-10', $this->updates()['board']);
        $this->on('2027-02-20');
        $this->assertSame('2027-02-11', $this->updates()['board']);

        // Already gone from the portal: correcting it there changes nothing members see
        $treasurer->update(['display_name' => 'Luis de Ejemplo']);
        $this->assertSame('2027-02-11', $this->updates()['board']);
    }

    public function test_an_end_written_late_moves_the_board_the_day_it_is_written(): void
    {
        $this->boardMember('Presidencia', 'Ana Ejemplo');
        $treasurer = $this->boardMember('Tesorería', 'Luis Ejemplo');

        $this->on('2027-02-20');
        $treasurer->update(['ends_on' => '2027-02-10']);

        $this->assertSame('2027-02-20', $this->updates()['board']);
    }

    public function test_correcting_an_end_written_by_mistake_moves_the_board(): void
    {
        $this->boardMember('Presidencia', 'Ana Ejemplo');
        $treasurer = $this->boardMember('Tesorería', 'Luis Ejemplo', ['ends_on' => '2027-01-31']);
        $this->on('2027-02-20');
        $this->assertSame('2027-02-01', $this->updates()['board']);

        $treasurer->update(['ends_on' => null]);
        $this->assertSame('2027-02-20', $this->updates()['board']);
    }

    public function test_writing_down_a_past_board_does_not_move_the_date(): void
    {
        $this->boardMember('Presidencia', 'Ana Ejemplo');
        $this->on('2027-02-20');
        $this->boardMember('Presidencia', 'Eva Ejemplo', ['starts_on' => '2018-01-01', 'ends_on' => '2023-12-31']);

        $this->assertSame('2027-01-10', $this->updates()['board']);
    }

    /**
     * The portal does not offer the copy of a proposal, only its text.
     */
    public function test_the_copy_of_a_proposal_does_not_move_the_rules_and_one_in_force_does(): void
    {
        $inForce = $this->inForce(RuleKind::Statutes, '2020-05-01');
        $rules = app(RuleVersionServiceInterface::class);
        // Kept from when it was a draft: a proposal takes no copy
        $proposal = $this->draft(RuleKind::Statutes);
        $rules->attachCopy($proposal, $this->pdfFixture());
        $rules->propose($proposal, new DateTimeImmutable('2027-06-01'));

        $this->on('2027-02-01');
        $rules->removeCopy($proposal);
        $this->assertSame('2027-01-10', $this->updates()['rules']);

        $rules->attachCopy($inForce, $this->pdfFixture());
        $this->assertSame('2027-02-01', $this->updates()['rules']);
    }

    public function test_a_draft_resolution_does_not_move_the_grants_and_a_published_one_does(): void
    {
        $grant = $this->grant('Ayuntamiento', 2026, 100000);
        $draft = $this->document(['type' => DocumentType::Other->value, 'status' => DocumentStatus::Draft->value]);
        $published = $this->document(['type' => DocumentType::Other->value]);

        $this->on('2027-02-01');
        $grant->update(['resolution_document_id' => $draft->id]);
        $this->assertSame('2027-01-10', $this->updates()['grants']);

        $this->on('2027-02-05');
        $draft->update(['status' => DocumentStatus::Published->value]);
        $this->assertSame('2027-02-05', $this->updates()['grants']);

        $this->on('2027-02-10');
        $grant->refresh()->update(['resolution_document_id' => $published->id]);
        $this->assertSame('2027-02-10', $this->updates()['grants']);
    }

    public function test_the_assembly_follows_what_is_shown_of_it(): void
    {
        $assembly = $this->assembly();
        $draft = $this->document(['title' => 'Convocatoria', 'type' => DocumentType::Notices->value, 'status' => DocumentStatus::Draft->value]);

        $this->on('2027-02-01');
        // A later one, and a notice still in draft, are not in the block
        $this->assembly(['held_at' => '2027-06-01 18:00:00']);
        $assembly->update(['notice_document_id' => $draft->id]);
        $this->assertSame('2027-01-10', $this->updates()['assembly']);

        $this->on('2027-02-03');
        $draft->update(['status' => DocumentStatus::Published->value]);
        $this->assertSame('2027-02-03', $this->updates()['assembly']);

        $this->on('2027-02-05');
        $assembly->update(['place' => 'Casa de cultura']);
        $this->assertSame('2027-02-05', $this->updates()['assembly']);

        $this->on('2027-02-07');
        $assembly->update(['second_call_at' => '2027-03-01 18:30:00']);
        $this->assertSame('2027-02-07', $this->updates()['assembly']);
    }

    public function test_the_held_assemblies_follow_what_is_shown_of_them(): void
    {
        $assembly = $this->assembly(['held_at' => '2026-03-01 18:00:00']);
        $this->assertArrayNotHasKey('held_assemblies', $this->updates());

        $this->on('2027-02-01');
        $assembly->update(['status' => AssemblyStatus::Held->value]);
        $this->assertSame('2027-02-01', $this->updates()['held_assemblies']);

        // Neither the link to attend online nor the second call is shown any more, nor are the assemblies not held
        $this->on('2027-02-02');
        $assembly->update(['online_url' => 'https://meet.example.org/a', 'second_call_at' => '2026-03-01 18:30:00']);
        $this->assembly(['held_at' => '2027-06-01 18:00:00']);
        $this->assertSame('2027-02-01', $this->updates()['held_assemblies']);

        // An old one counts as much as the latest
        $this->on('2027-02-03');
        $this->assembly(['held_at' => '2020-03-01 18:00:00', 'status' => AssemblyStatus::Held->value]);
        $this->assertSame('2027-02-03', $this->updates()['held_assemblies']);

        $this->on('2027-02-05');
        $assembly->update(['place' => 'Casa de cultura']);
        $this->assertSame('2027-02-05', $this->updates()['held_assemblies']);
    }

    public function test_the_held_assemblies_follow_their_published_minutes(): void
    {
        $assembly = $this->assembly(['held_at' => '2026-03-01 18:00:00', 'status' => AssemblyStatus::Held->value]);

        $this->on('2027-02-01');
        $minutes = $this->document(['status' => DocumentStatus::Draft->value, 'assembly_id' => $assembly->id]);
        $this->assertSame('2027-01-10', $this->updates()['held_assemblies']);

        $this->on('2027-02-03');
        $minutes->update(['status' => DocumentStatus::Published->value]);
        $this->assertSame('2027-02-03', $this->updates()['held_assemblies']);

        $this->on('2027-02-05');
        app(DocumentServiceInterface::class)->approve($minutes->id, '2027-02-05', null);
        $this->assertSame('2027-02-05', $this->updates()['held_assemblies']);

        // Taking something away never moves it: what is left changed on the 10th of January
        $this->on('2027-02-10');
        $minutes->refresh()->update(['status' => DocumentStatus::Draft->value]);
        $this->assertSame('2027-01-10', $this->updates()['held_assemblies']);
    }

    /**
     * Minutes published before being linked show up in the block that day, and in the list of
     * documents nothing changes.
     */
    public function test_linking_published_minutes_moves_the_held_assembly_they_join_only(): void
    {
        $held = ['status' => AssemblyStatus::Held->value];
        $first = $this->assembly(['held_at' => '2026-03-01 18:00:00', ...$held]);
        $second = $this->assembly(['held_at' => '2026-04-01 18:00:00', ...$held]);
        $minutes = $this->document();

        $this->on('2027-02-01');
        $minutes->update(['assembly_id' => $first->id]);
        $this->assertSame('2027-02-01', $this->updates()['held_assemblies']);
        $this->assertSame('2027-01-10', $this->updates()['documents']);

        $this->on('2027-02-03');
        $minutes->update(['assembly_id' => $second->id]);
        $this->assertSame('2027-02-03', $second->refresh()->visible_changed_at?->toDateString());
        $this->assertSame('2027-02-01', $first->refresh()->visible_changed_at?->toDateString());

        $this->on('2027-02-05');
        $minutes->update(['assembly_id' => null]);
        $this->assertSame('2027-02-03', $this->updates()['held_assemblies']);
    }

    public function test_linking_minutes_to_an_assembly_still_called_does_not_move_the_next_assembly(): void
    {
        $assembly = $this->assembly();
        $minutes = $this->document();

        $this->on('2027-02-01');
        $minutes->update(['assembly_id' => $assembly->id]);

        $this->assertSame('2027-01-10', $this->updates()['assembly']);
    }

    public function test_taking_a_notice_or_a_resolution_away_does_not_move_the_date(): void
    {
        $notice = $this->document(['type' => DocumentType::Notices->value]);
        $resolution = $this->document(['type' => DocumentType::Other->value]);
        $next = $this->assembly(['notice_document_id' => $notice->id]);
        $held = $this->assembly(['held_at' => '2026-03-01 18:00:00', 'status' => AssemblyStatus::Held->value, 'notice_document_id' => $notice->id]);
        $grant = $this->grant('Ayuntamiento', 2026, 100000, ['resolution_document_id' => $resolution->id]);

        $this->on('2027-02-01');
        $next->update(['notice_document_id' => null]);
        $held->update(['notice_document_id' => null]);
        $grant->update(['resolution_document_id' => null]);

        $updates = $this->updates();
        $this->assertSame(['2027-01-10', '2027-01-10', '2027-01-10'], [$updates['assembly'], $updates['held_assemblies'], $updates['grants']]);
    }

    public function test_the_association_follows_the_facts_shown_wherever_they_are_written(): void
    {
        $settings = app(SettingsServiceInterface::class);
        $settings->set('legal_entity_name', 'Asociación Lúdica de Ejemplo');
        $this->assertSame('2027-01-10', $this->updates()['association']);

        // Not one of the facts, and one that is still the core's example
        $this->on('2027-02-01');
        $settings->set('legal_entity_phone', '600 000 001');
        $settings->set('legal_entity_cif', 'G00000000');
        $this->assertSame('2027-01-10', $this->updates()['association']);

        $this->on('2027-02-05');
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(scope: 'Nacional'));
        $this->assertSame('2027-02-05', $this->updates()['association']);

        $this->on('2027-02-10');
        $settings->set('legal_entity_cif', 'G12345678');
        $this->assertSame('2027-02-10', $this->updates()['association']);
    }

    public function test_the_introduction_follows_its_text(): void
    {
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(introduction: 'Hola'));
        $this->on('2027-02-01');
        app(PortalSettingsInterface::class)->save(new PortalSettingsDTO(introduction: 'Hola', scope: 'Nacional'));

        $this->assertSame('2027-01-10', $this->updates()['introduction']);
    }

    public function test_the_requests_follow_the_members_own_ones(): void
    {
        Notification::fake();
        $requests = app(DocumentRequestServiceInterface::class);
        $own = $requests->submit($this->member->id, 'Acta de 2024', 'Leerla');

        $this->on('2027-02-01');
        $requests->submit($this->member()->id, 'Cuentas', 'Revisarlas');
        $this->assertSame('2027-01-10', $this->updates()['requests']);

        $this->on('2027-02-05');
        $requests->close($own, $this->member->id, RequestStatus::Granted, 'Publicada.');
        $this->assertSame('2027-02-05', $this->updates()['requests']);
    }

    private function on(string $day): void
    {
        $this->travelTo(Carbon::parse($day.' 12:00:00', 'UTC'));
    }

    /**
     * @return array<string, string>
     */
    private function updates(): array
    {
        $updates = $this->actingAs($this->member)->get('/transparencia')->assertOk()->inertiaProps('updates');
        $this->assertIsArray($updates);

        return $updates;
    }
}
