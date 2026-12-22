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
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\TransparencyServiceProvider;

/**
 * What a member asked the board for, with the answer, and never who closed it. Whoever closes
 * requests gets the outcome and the day of each one, never whose it was nor what it said. Erasing an account deletes its requests, with the notices, mutes and
 * digest lines about each one; the requests it closed belong to others and only lose its id.
 */
final readonly class DocumentRequestsPersonalDataSource implements PersonalDataSourceInterface
{
    private const int CHUNK = 100;

    public function __construct(
        private SiteNotificationServiceInterface $notices,
        private MailSubjectMuteServiceInterface $mutes,
        private TimezoneServiceInterface $timezone,
    ) {}

    public function key(): string
    {
        return 'transparency.document-requests';
    }

    public function label(): string
    {
        return __('transparency::personal_data.requests.label');
    }

    public function describe(): array
    {
        return [
            new PersonalDataCategoryDTO(
                __('transparency::personal_data.requests.category'),
                __('transparency::personal_data.requests.purpose'),
                PersonalDataLegalBasis::LegalObligation,
            ),
            new PersonalDataCategoryDTO(
                __('transparency::personal_data.answered.category'),
                __('transparency::personal_data.answered.purpose'),
                PersonalDataLegalBasis::LegitimateInterests,
            ),
        ];
    }

    public function exportFor(PersonalDataSubject $subject): PersonalDataExportDTO
    {
        if ($subject->userId() === null) {
            return PersonalDataExportDTO::nothing();
        }

        $data = ['requests' => [], 'answered' => []];
        $records = [];
        $requests = DocumentRequestModel::query()->where('user_id', $subject->userId())->orderBy('created_at')->orderBy('id')->get();
        $notYet = __('transparency::personal_data.requests.no_answer');

        foreach ($requests as $request) {
            $data['requests'][] = [
                'id' => $request->id,
                'document' => $request->document,
                'purpose' => $request->details(),
                'asked_at' => $this->timezone->iso($request->created_at),
                'status' => $request->status->value,
                'response' => $request->response,
                'answered_at' => $this->timezone->iso($request->closed_at),
            ];
            $records[] = new PersonalDataRecordDTO(__('transparency::personal_data.requests.record'), [
                __('transparency::personal_data.requests.fields.document') => $request->document,
                ...($request->details() === null ? [] : [__('transparency::personal_data.requests.fields.purpose') => $request->details()]),
                __('transparency::personal_data.requests.fields.asked_at') => $request->created_at === null ? '' : $this->timezone->format($request->created_at),
                __('transparency::personal_data.requests.fields.status') => __('transparency::messages.requests.panel.statuses.'.$request->status->value),
                __('transparency::personal_data.requests.fields.response') => $request->response ?? $notYet,
                __('transparency::personal_data.requests.fields.answered_at') => $request->closed_at === null ? $notYet : $this->timezone->format($request->closed_at),
            ]);
        }

        // Only these columns are read: the rest belongs to whoever asked
        $answered = DocumentRequestModel::query()->where('closed_by', $subject->userId())->orderBy('closed_at')->orderBy('id')->get(['status', 'closed_at']);

        foreach ($answered as $request) {
            $data['answered'][] = [
                'status' => $request->status->value,
                'answered_at' => $this->timezone->iso($request->closed_at),
            ];
            $records[] = new PersonalDataRecordDTO(__('transparency::personal_data.answered.record'), [
                __('transparency::personal_data.answered.fields.status') => __('transparency::messages.requests.panel.statuses.'.$request->status->value),
                __('transparency::personal_data.answered.fields.answered_at') => $request->closed_at === null ? '' : $this->timezone->format($request->closed_at),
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
            $ids = DocumentRequestModel::query()->where('user_id', $userId)->orderBy('id')->limit(self::CHUNK)->pluck('id');

            foreach ($ids as $id) {
                $this->notices->forgetSubject(TransparencyServiceProvider::SUBJECT_REQUEST, (string) $id);
                $this->mutes->forgetSubject(TransparencyServiceProvider::SUBJECT_REQUEST, (string) $id);
            }

            DocumentRequestModel::query()->whereIn('id', $ids)->delete();
        } while ($ids->count() === self::CHUNK);

        $closed = DocumentRequestModel::query()->where('closed_by', $userId)->update(['closed_by' => null]);

        return $closed > 0 ? PersonalDataErasureDTO::anonymized() : PersonalDataErasureDTO::erased();
    }
}
