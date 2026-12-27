<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataCategoryDTO;
use App\Application\PersonalData\DTOs\PersonalDataErasureDTO;
use App\Application\PersonalData\DTOs\PersonalDataExportDTO;
use App\Application\PersonalData\DTOs\PersonalDataRecordDTO;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\PersonalData\PersonalDataLegalBasis;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Domain\Privacy\ValueObjects\RetentionPeriod;
use DateTimeImmutable;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;

/**
 * The positions of the board linked to an account. Erasing it drops the links at once, so nothing
 * says any more whose positions they were; the written names stay as long as BoardNames says. A name
 * past its period goes in the same erasure.
 *
 * With the period switched off the names stay with no day to tell. An unreadable one fails the erasure,
 * as the contract asks: never a default one.
 */
final readonly class BoardPositionsPersonalDataSource implements PersonalDataSourceInterface
{
    public function __construct(
        private BoardNames $names,
        private TimezoneServiceInterface $timezone,
    ) {}

    public function key(): string
    {
        return 'transparency.board-positions';
    }

    public function label(): string
    {
        return __('transparency::personal_data.board.label');
    }

    public function describe(): array
    {
        return [new PersonalDataCategoryDTO(
            __('transparency::personal_data.board.category'),
            __('transparency::personal_data.board.purpose'),
            PersonalDataLegalBasis::LegitimateInterests,
        )];
    }

    public function exportFor(PersonalDataSubject $subject): PersonalDataExportDTO
    {
        $data = [];
        $records = [];

        foreach ($this->positionsOf($subject) as $entry) {
            $data[] = [
                'id' => $entry->id,
                'position' => $entry->position,
                'name' => $entry->display_name,
                'starts_on' => $entry->starts_on->format('Y-m-d'),
                'ends_on' => $entry->ends_on?->format('Y-m-d'),
            ];
            $records[] = new PersonalDataRecordDTO(__('transparency::personal_data.board.record'), [
                __('transparency::personal_data.board.fields.position') => $entry->position,
                __('transparency::personal_data.board.fields.name') => $entry->shownName(),
                __('transparency::personal_data.board.fields.starts_on') => $entry->starts_on->format('d/m/Y'),
                __('transparency::personal_data.board.fields.ends_on') => $entry->ends_on?->format('d/m/Y') ?? __('transparency::messages.board.in_force'),
            ]);
        }

        return $records === [] ? PersonalDataExportDTO::nothing() : new PersonalDataExportDTO(['positions' => $data], $records);
    }

    public function eraseFor(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        $userId = $subject->userId();
        $entries = $userId === null ? null : BoardMemberModel::query()->where('user_id', $userId)->orderBy('id')->lockForUpdate()->get();

        if ($userId === null || $entries === null || $entries->isEmpty()) {
            return PersonalDataErasureDTO::erased();
        }

        // Before anything is written: one that cannot be read leaves everything as it was
        $period = $this->names->period();
        $this->names->release($userId);

        if (! $period instanceof RetentionPeriod) {
            return $entries->contains(static fn (BoardMemberModel $entry): bool => $entry->display_name !== null)
                ? PersonalDataErasureDTO::retainedIndefinitely(__('transparency::personal_data.board.kept_no_end'))
                : PersonalDataErasureDTO::anonymized();
        }

        $this->names->eraseExpiredOf($entries, $period);

        $today = $this->timezone->today();
        $latest = null;
        $asIfItEndedToday = false;

        foreach ($entries as $entry) {
            $until = $this->names->keptUntil($entry->ends_on, $period);

            if ($entry->display_name === null || $until <= $today) {
                continue;
            }

            // The reason is the one of the position that gives the day; of two with the same day,
            // the one still held, whose name may stay longer
            if (! $latest instanceof DateTimeImmutable || $until > $latest) {
                $latest = $until;
                $asIfItEndedToday = $entry->ends_on === null;
            } elseif ($until == $latest && $entry->ends_on === null) {
                $asIfItEndedToday = true;
            }
        }

        if (! $latest instanceof DateTimeImmutable) {
            return PersonalDataErasureDTO::anonymized();
        }

        return $asIfItEndedToday
            ? PersonalDataErasureDTO::retainedAtLeastUntil($latest, trans_choice('transparency::personal_data.board.kept_while_held', $period->amount))
            : PersonalDataErasureDTO::retainedByLaw($latest, trans_choice('transparency::personal_data.board.kept', $period->amount));
    }

    /**
     * @return iterable<BoardMemberModel>
     */
    private function positionsOf(PersonalDataSubject $subject): iterable
    {
        return $subject->userId() === null
            ? []
            : BoardMemberModel::query()->where('user_id', $subject->userId())->orderBy('starts_on')->orderBy('id')->get();
    }
}
