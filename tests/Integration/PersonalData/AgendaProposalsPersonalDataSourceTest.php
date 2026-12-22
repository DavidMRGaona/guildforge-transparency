<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Domain\PersonalData\PersonalDataErasureOutcome;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Carbon;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\ProposalStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;
use Modules\Transparency\Infrastructure\PersonalData\AgendaProposalsPersonalDataSource;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;

/**
 * What a member proposed for the agenda: handed over with the board's answer, never with who gave
 * it, and deleted with the account. Whoever answers only reads how and when they closed each.
 */
final class AgendaProposalsPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    protected ?string $moduleName = 'transparency';

    protected function personalDataSource(): PersonalDataSourceInterface
    {
        return $this->app->make(AgendaProposalsPersonalDataSource::class);
    }

    protected function seedPersonalData(PersonalDataSubject $subject, PersonalDataPerson $person): void
    {
        AgendaProposalModel::query()->create([
            'user_id' => $subject->userId(),
            'point' => 'Propuesta de '.$person->name(),
            'reason' => 'Escribidme a '.$person->email.' o al '.$person->phone,
            'status' => ProposalStatus::Accepted,
            'response' => 'Hola, '.$person->firstName.': la llevaremos.',
            'closed_by' => UserModel::factory()->create()->id,
            'closed_at' => now(),
        ]);
    }

    protected function personalDataTables(): array
    {
        return ['transparency_agenda_proposals'];
    }

    public function test_the_authors_copy_holds_the_proposal_and_the_answer_and_never_who_gave_it(): void
    {
        $member = UserModel::factory()->create();
        $manager = UserModel::factory()->create(['name' => 'Gestora Cuenta', 'display_name' => 'Gestora Pública']);
        $this->travelTo(Carbon::parse('2027-02-15 10:00:00', 'Europe/Madrid'));
        $closed = $this->proposal($member, ['assembly_kind' => AssemblyKind::Ordinary, 'assembly_held_at' => Carbon::parse('2027-03-01 18:00:00', 'UTC')]);
        $this->travelTo(Carbon::parse('2027-02-16 00:30:00', 'Europe/Madrid'));
        $closed->update(['status' => ProposalStatus::Accepted, 'response' => 'La llevaremos.', 'closed_by' => $manager->id, 'closed_at' => now()]);
        $this->proposal($member);

        $export = $this->personalDataSource()->exportFor(PersonalDataSubject::forAccount($member->id));

        $this->assertSame([
            'Punto propuesto' => 'Mesas nuevas',
            'Motivo' => 'Cojean',
            'Para' => 'Asamblea general ordinaria del 01/03/2027',
            'Enviada el' => '15/02/2027 10:00',
            'Estado' => 'Aceptada',
            'Respuesta de la junta' => 'La llevaremos.',
            'Respondida el' => '16/02/2027 00:30',
        ], $export->records[0]->fields);
        $this->assertSame('Una próxima asamblea', $export->records[1]->fields['Para']);
        $this->assertSame('Sin respuesta', $export->records[1]->fields['Respuesta de la junta']);
        $this->assertCount(2, $export->data['proposals']);
        $this->assertSame([], $export->data['answered']);

        $everything = json_encode([$export->data, $export->records], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString($manager->id, $everything);
        $this->assertStringNotContainsString('Gestora', $everything);
    }

    public function test_who_closes_them_gets_only_the_outcome_and_the_day_and_erasing_them_only_drops_that_link(): void
    {
        $member = UserModel::factory()->create(['display_name' => 'Socia Pública']);
        $manager = UserModel::factory()->create();
        $proposal = $this->proposal($member);
        $proposal->update(['status' => ProposalStatus::Rejected, 'response' => 'No procede', 'closed_by' => $manager->id, 'closed_at' => Carbon::parse('2027-02-16 00:30:00', 'Europe/Madrid')]);
        $source = $this->personalDataSource();
        $subject = PersonalDataSubject::forAccount($manager->id);

        $export = $source->exportFor($subject);
        $this->assertSame([], $export->data['proposals']);
        $this->assertSame(['status', 'answered_at'], array_keys($export->data['answered'][0]));
        $this->assertCount(1, $export->records);
        $this->assertSame(['Resultado' => 'Rechazada', 'Fecha' => '16/02/2027 00:30'], $export->records[0]->fields);
        $everything = json_encode([$export->data, $export->records], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([$proposal->id, $member->id, 'Socia', 'Mesas', 'Cojean', 'No procede'] as $private) {
            $this->assertStringNotContainsString($private, $everything);
        }

        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $source->eraseFor($subject)->outcome);
        $proposal->refresh();
        $this->assertNull($proposal->closed_by);
        $this->assertSame($member->id, $proposal->user_id);
        $this->assertSame('No procede', $proposal->response);
        $this->assertNotNull($proposal->closed_at);
        $this->assertTrue($source->exportFor($subject)->isEmpty());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function proposal(UserModel $member, array $attributes = []): AgendaProposalModel
    {
        return AgendaProposalModel::query()->create([
            'user_id' => $member->id,
            'point' => 'Mesas nuevas',
            'reason' => 'Cojean',
            'status' => ProposalStatus::Pending,
            ...$attributes,
        ]);
    }
}
