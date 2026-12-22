<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\PersonalData;

use App\Application\Mail\Services\MailSubjectMuteServiceInterface;
use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataCategoryDTO;
use App\Application\PersonalData\DTOs\PersonalDataErasureDTO;
use App\Application\PersonalData\DTOs\PersonalDataExportDTO;
use App\Application\PersonalData\DTOs\PersonalDataRecordDTO;
use App\Application\Services\TimezoneServiceInterface;
use App\Application\SiteNotifications\Services\SiteNotificationServiceInterface;
use App\Domain\PersonalData\PersonalDataLegalBasis;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\TransparencyServiceProvider;

/**
 * What a member proposed for an agenda, with the answer, and never who closed it. Whoever closes
 * proposals gets the outcome and the day of each one, never whose it was nor what it said. Erasing
 * an account deletes its proposals, with the notices, mutes and digest lines about each one; those
 * it closed belong to others and only lose its id.
 */
final readonly class AgendaProposalsPersonalDataSource implements PersonalDataSourceInterface
{
    private const int CHUNK = 100;

    public function __construct(
        private SiteNotificationServiceInterface $notices,
        private MailSubjectMuteServiceInterface $mutes,
        private TimezoneServiceInterface $timezone,
    ) {}

    public function key(): string
    {
        return 'transparency.agenda-proposals';
    }

    public function label(): string
    {
        return $this->text('label');
    }

    public function describe(): array
    {
        return [
            new PersonalDataCategoryDTO($this->text('category'), $this->text('purpose'), PersonalDataLegalBasis::Contract),
            new PersonalDataCategoryDTO($this->text('answered.category'), $this->text('answered.purpose'), PersonalDataLegalBasis::LegitimateInterests),
        ];
    }

    public function exportFor(PersonalDataSubject $subject): PersonalDataExportDTO
    {
        $userId = $subject->userId();

        if ($userId === null) {
            return PersonalDataExportDTO::nothing();
        }

        $data = ['proposals' => [], 'answered' => []];
        $records = [];
        $own = AgendaProposalModel::query()->with('assembly')->where('user_id', $userId)->orderBy('created_at')->orderBy('id')->get();

        foreach ($own as $proposal) {
            $assembly = $this->assembly($proposal);
            $data['proposals'][] = [
                'id' => $proposal->id,
                'point' => $proposal->point,
                'reason' => $proposal->reason,
                'assembly' => $assembly,
                'sent_at' => $this->timezone->iso($proposal->created_at),
                'status' => $proposal->status->value,
                'response' => $proposal->response,
                'answered_at' => $this->timezone->iso($proposal->closed_at),
            ];
            $records[] = new PersonalDataRecordDTO($this->text('record'), [
                $this->text('fields.point') => $proposal->point,
                $this->text('fields.reason') => $proposal->reason,
                $this->text('fields.assembly') => $assembly ?? (string) __('transparency::messages.proposals.panel.no_assembly'),
                $this->text('fields.sent_at') => $proposal->created_at === null ? '' : $this->timezone->format($proposal->created_at),
                $this->text('fields.status') => $proposal->status->label(),
                $this->text('fields.response') => $proposal->response ?? $this->text('no_answer'),
                $this->text('fields.answered_at') => $proposal->closed_at === null ? $this->text('no_answer') : $this->timezone->format($proposal->closed_at),
            ]);
        }

        // Only these columns are read: the rest belongs to whoever proposed it
        $answered = AgendaProposalModel::query()->where('closed_by', $userId)->orderBy('closed_at')->orderBy('id')->get(['status', 'closed_at']);

        foreach ($answered as $proposal) {
            $data['answered'][] = [
                'status' => $proposal->status->value,
                'answered_at' => $this->timezone->iso($proposal->closed_at),
            ];
            $records[] = new PersonalDataRecordDTO($this->text('answered.record'), [
                $this->text('answered.fields.status') => $proposal->status->label(),
                $this->text('answered.fields.answered_at') => $proposal->closed_at === null ? '' : $this->timezone->format($proposal->closed_at),
            ]);
        }

        return $records === [] ? PersonalDataExportDTO::nothing() : new PersonalDataExportDTO($data, $records);
    }

    public function eraseFor(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        $userId = $subject->userId();

        if ($userId === null) {
            return PersonalDataErasureDTO::erased();
        }

        do {
            $ids = AgendaProposalModel::query()->where('user_id', $userId)->orderBy('id')->limit(self::CHUNK)->pluck('id');

            foreach ($ids as $id) {
                $this->notices->forgetSubject(TransparencyServiceProvider::SUBJECT_PROPOSAL, (string) $id);
                $this->mutes->forgetSubject(TransparencyServiceProvider::SUBJECT_PROPOSAL, (string) $id);
            }

            AgendaProposalModel::query()->whereIn('id', $ids)->delete();
        } while ($ids->count() === self::CHUNK);

        $closed = AgendaProposalModel::query()->where('closed_by', $userId)->update(['closed_by' => null]);

        return $closed > 0 ? PersonalDataErasureDTO::anonymized() : PersonalDataErasureDTO::erased();
    }

    /** «Asamblea general ordinaria del 01/03/2027»; null when it was for none in particular */
    private function assembly(AgendaProposalModel $proposal): ?string
    {
        $assembly = $proposal->intendedAssembly();

        return $assembly instanceof AssemblyModel ? (string) __('transparency::messages.assemblies.record_title', [
            'title' => $assembly->kind->title(),
            'date' => $this->timezone->format($assembly->held_at, 'd/m/Y'),
        ]) : null;
    }

    private function text(string $key): string
    {
        return (string) __('transparency::personal_data.proposals.'.$key);
    }
}
