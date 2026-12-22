<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices;

use Illuminate\Support\Facades\DB;
use Modules\Transparency\Application\DTOs\PublishedItemDTO;
use Modules\Transparency\Application\Services\PublishedItemsInterface;
use Modules\Transparency\Domain\Notices\Publication;
use Modules\Transparency\Infrastructure\Notices\Models\AnnouncementModel;
use Modules\Transparency\Infrastructure\Notices\Models\NoticeWaitModel;
use Modules\Transparency\Notifications\PublicationsNotification;

/**
 * Sends the notice whose wait is over: everything published meanwhile that members can still read.
 */
final readonly class PublicationNoticeDelivery
{
    public function __construct(
        private PublishedItemsInterface $items,
        private MemberNoticeDelivery $members,
    ) {}

    public function deliver(string $dueAt): void
    {
        DB::transaction(function () use ($dueAt): void {
            $wait = NoticeWaitModel::locked(NoticeWaitModel::PUBLICATIONS);

            // Sent already, or a later publication started the wait again with a job of its own
            if ($wait->due_at === null || ! $wait->due_at->equalTo($dueAt)) {
                return;
            }

            $wait->update(['started_at' => null, 'due_at' => null]);

            $waiting = AnnouncementModel::query()->whereNull('announced_at')->orderBy('id')->get();
            $readable = array_map(
                static fn (PublishedItemDTO $item): Publication => $item->publication,
                $this->items->stillReadable(array_values($waiting->map(static fn (AnnouncementModel $row): Publication => $row->publication())->all())),
            );

            // Taken down, withdrawn or in a hidden block: nobody was told, so publishing it again tells
            $told = $waiting->filter(static fn (AnnouncementModel $row): bool => in_array($row->publication(), $readable, false));
            AnnouncementModel::query()->whereKey($waiting->diff($told)->modelKeys())->delete();

            if ($readable === []) {
                return;
            }

            $noticeId = $this->members->start(static fn (string $id): PublicationsNotification => new PublicationsNotification($id, $readable));
            $told->each(static fn (AnnouncementModel $row) => $row->update(['notice_id' => $noticeId, 'announced_at' => now()]));
        });
    }
}
