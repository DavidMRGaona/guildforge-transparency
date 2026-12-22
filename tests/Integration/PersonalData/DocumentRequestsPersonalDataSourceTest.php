<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Integration\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Domain\PersonalData\PersonalDataErasureOutcome;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Carbon;
use Modules\Transparency\Domain\Enums\RequestStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\Infrastructure\PersonalData\DocumentRequestsPersonalDataSource;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;

/**
 * What a member asked the board for: handed over with the board's answer, never with who gave it,
 * and deleted with the account. Whoever answers requests only reads how and when they closed each.
 */
final class DocumentRequestsPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    protected ?string $moduleName = 'transparency';

    protected function personalDataSource(): PersonalDataSourceInterface
    {
        return $this->app->make(DocumentRequestsPersonalDataSource::class);
    }

    protected function seedPersonalData(PersonalDataSubject $subject, PersonalDataPerson $person): void
    {
        DocumentRequestModel::query()->create([
            'user_id' => $subject->userId(),
            'document' => 'Contrato firmado por '.$person->name(),
            'purpose' => 'Escribidme a '.$person->email.' o al '.$person->phone,
            'status' => RequestStatus::Granted,
            'response' => 'Hola, '.$person->firstName.': te lo enviamos.',
            'closed_by' => UserModel::factory()->create()->id,
            'closed_at' => now(),
        ]);
    }

    protected function personalDataTables(): array
    {
        return ['transparency_document_requests'];
    }

    public function test_the_export_holds_the_request_and_the_answer(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00', 'Europe/Madrid'));
        $member = UserModel::factory()->create();
        $answered = $this->request($member, 'Cuentas de 2025', 'Preparar la asamblea');
        $this->travelTo(Carbon::parse('2026-06-16 00:30:00', 'Europe/Madrid'));
        $answered->update(['status' => RequestStatus::Granted, 'response' => 'Aquí las tienes', 'closed_at' => now()]);
        $this->request($member, 'Acta de 2020', 'Comprobar un acuerdo');

        $export = $this->personalDataSource()->exportFor(PersonalDataSubject::forAccount($member->id));

        $this->assertCount(2, $export->data['requests']);
        $first = $export->data['requests'][0];
        $this->assertSame($answered->id, $first['id']);
        $this->assertSame('Cuentas de 2025', $first['document']);
        $this->assertSame('Preparar la asamblea', $first['purpose']);
        $this->assertSame('granted', $first['status']);
        $this->assertSame('Aquí las tienes', $first['response']);
        $this->assertTrue(Carbon::parse($first['asked_at'])->equalTo(Carbon::parse('2026-06-15 10:00:00', 'Europe/Madrid')));
        $this->assertTrue(Carbon::parse($first['answered_at'])->equalTo(Carbon::parse('2026-06-16 00:30:00', 'Europe/Madrid')));
        $this->assertNull($export->data['requests'][1]['response']);
        $this->assertNull($export->data['requests'][1]['answered_at']);

        $this->assertSame([
            'Qué se pidió' => 'Cuentas de 2025',
            'Más detalles' => 'Preparar la asamblea',
            'Pedida el' => '15/06/2026 10:00',
            'Estado' => 'Atendida',
            'Respuesta de la junta' => 'Aquí las tienes',
            'Respondida el' => '16/06/2026 00:30',
        ], $export->records[0]->fields);
        $this->assertSame('Sin respuesta', $export->records[1]->fields['Respuesta de la junta']);
    }

    public function test_a_request_without_details_leaves_no_empty_field(): void
    {
        $member = UserModel::factory()->create();
        $this->request($member, 'Acta de 2020', '');

        $export = $this->personalDataSource()->exportFor(PersonalDataSubject::forAccount($member->id));

        $this->assertNull($export->data['requests'][0]['purpose']);
        $this->assertSame(
            ['Qué se pidió', 'Pedida el', 'Estado', 'Respuesta de la junta', 'Respondida el'],
            array_keys($export->records[0]->fields),
        );
    }

    public function test_who_closed_the_request_is_never_in_the_members_copy(): void
    {
        $member = UserModel::factory()->create();
        $manager = UserModel::factory()->create(['name' => 'Gestora Cuenta', 'display_name' => 'Gestora Pública']);
        $this->request($member)->update(['status' => RequestStatus::Rejected, 'response' => 'No procede', 'closed_by' => $manager->id, 'closed_at' => now()]);

        $export = $this->personalDataSource()->exportFor(PersonalDataSubject::forAccount($member->id));
        $everything = json_encode([$export->data, $export->records], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $this->assertSame([], $export->data['answered']);
        $this->assertStringContainsString('No procede', $everything);
        $this->assertStringNotContainsString($manager->id, $everything);
        $this->assertStringNotContainsString('Gestora', $everything);
    }

    /**
     * What the board's member did is theirs to read; whose request it was and what it said is not
     */
    public function test_who_closes_requests_gets_only_the_outcome_and_the_day_of_each_one(): void
    {
        $member = UserModel::factory()->create(['name' => 'Socia Cuenta', 'display_name' => 'Socia Pública']);
        $manager = UserModel::factory()->create();
        $request = $this->request($member, 'Contrato del local', 'Revisar el alquiler');
        $closedAt = Carbon::parse('2026-06-16 00:30:00', 'Europe/Madrid');
        $request->update(['status' => RequestStatus::Rejected, 'response' => 'No procede', 'closed_by' => $manager->id, 'closed_at' => $closedAt]);

        $source = $this->personalDataSource();
        $export = $source->exportFor(PersonalDataSubject::forAccount($manager->id));

        $this->assertSame([], $export->data['requests']);
        $this->assertCount(1, $export->data['answered']);
        $this->assertSame(['status', 'answered_at'], array_keys($export->data['answered'][0]));
        $this->assertSame('rejected', $export->data['answered'][0]['status']);
        $this->assertTrue(Carbon::parse($export->data['answered'][0]['answered_at'])->equalTo($closedAt));
        $this->assertCount(1, $export->records);
        $this->assertSame(['Resultado' => 'Rechazada', 'Fecha' => '16/06/2026 00:30'], $export->records[0]->fields);

        $everything = json_encode([$export->data, $export->records], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([$request->id, $member->id, 'Socia', 'Contrato', 'alquiler', 'No procede'] as $private) {
            $this->assertStringNotContainsString($private, $everything);
        }

        $this->assertCount(2, $source->describe());
        $source->eraseFor(PersonalDataSubject::forAccount($manager->id));
        $this->assertTrue($source->exportFor(PersonalDataSubject::forAccount($manager->id))->isEmpty());
    }

    public function test_erasing_who_closed_a_request_only_drops_that_link(): void
    {
        $member = UserModel::factory()->create();
        $manager = UserModel::factory()->create();
        $request = $this->request($member);
        $request->update(['status' => RequestStatus::Granted, 'response' => 'Sí', 'closed_by' => $manager->id, 'closed_at' => now()]);

        $erasure = $this->personalDataSource()->eraseFor(PersonalDataSubject::forAccount($manager->id));

        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $erasure->outcome);
        $request = DocumentRequestModel::query()->findOrFail($request->id);
        $this->assertNull($request->closed_by);
        $this->assertSame($member->id, $request->user_id);
        $this->assertSame('Sí', $request->response);
        $this->assertNotNull($request->closed_at);
    }

    private function request(UserModel $member, string $document = 'Cuentas', string $purpose = 'Verlas'): DocumentRequestModel
    {
        return DocumentRequestModel::query()->create([
            'user_id' => $member->id,
            'document' => $document,
            'purpose' => $purpose,
            'status' => RequestStatus::Pending,
        ]);
    }
}
