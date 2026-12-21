<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Services;

use Modules\Transparency\Domain\LatestDay;
use App\Application\Profiles\Services\ProfileCardServiceInterface;
use App\Application\Services\TimezoneServiceInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Log;
use Modules\Transparency\Application\DTOs\BoardEntryDTO;
use Modules\Transparency\Application\Services\BoardRosterInterface;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\BoardMemberModel;
use Throwable;

final readonly class EloquentBoardRoster implements BoardRosterInterface
{
    public function __construct(
        private TimezoneServiceInterface $timezone,
        private ProfileCardServiceInterface $cards,
        private UpdateDay $updateDay,
    ) {}

    public function current(?Authenticatable $viewer): array
    {
        $today = $this->timezone->today()->format('Y-m-d');

        $entries = BoardMemberModel::query()
            ->inForceOn($today)
            ->orderBy('sort')
            ->orderBy('starts_on')
            ->orderBy('display_name')
            ->orderBy('id')
            ->get()
            ->map(fn (BoardMemberModel $entry): BoardEntryDTO => new BoardEntryDTO(
                position: $entry->position,
                name: $entry->display_name,
                startsOn: $entry->starts_on->format('Y-m-d'),
                profileUrl: $entry->user_id === null ? null : $this->profileUrl($entry->user_id, $viewer),
                // Written ahead of time, it changes what members see the day it starts
                updatedOn: LatestDay::of($this->updateDay->of($entry->visible_changed_at), $entry->starts_on->format('Y-m-d')),
            ))
            ->all();

        return array_values($entries);
    }

    /**
     * Only what the profile card says this viewer may see: its address, never anything of the
     * account. The card service never throws, but a failure here must not cost the board.
     */
    private function profileUrl(string $userId, ?Authenticatable $viewer): ?string
    {
        try {
            return $this->cards->card($userId, $viewer)?->url;
        } catch (Throwable $exception) {
            Log::warning('Transparency board: the profile card could not be read', [
                'user_id' => $userId,
                'exception' => $exception::class,
            ]);

            return null;
        }
    }
}
