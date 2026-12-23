<?php

declare(strict_types=1);

namespace Modules\Transparency\Notifications;

use App\Application\Mail\Contracts\HasMailDigestLine;
use App\Application\Mail\DTOs\MailDigestLineDTO;
use App\Application\Mail\DTOs\MailSubjectDTO;
use App\Application\SiteNotifications\DTOs\SiteNotificationDTO;
use App\Application\SiteNotifications\DTOs\SiteNotificationGroupDTO;
use App\Notifications\Support\LiteralMailLine;
use Closure;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\Transparency\Application\DTOs\PublishedItemDTO;
use Modules\Transparency\Application\Services\PublishedItemsInterface;
use Modules\Transparency\Domain\Enums\AnnouncedThing;
use Modules\Transparency\Domain\Notices\Publication;
use Modules\Transparency\Infrastructure\Notices\Models\AnnouncementModel;
use Modules\Transparency\Infrastructure\Notices\PublicationDestination;
use Modules\Transparency\TransparencyServiceProvider;

/**
 * Tells the members what was published for them: the kind and title of each document and version of
 * the rules, and a link to where they are seen (PublicationDestination). Never a file nor the address
 * of one. Everything is read when it is delivered, so what was taken down meanwhile is not named.
 */
final class PublicationsNotification extends MemberNotification implements HasMailDigestLine
{
    /** Its subject is the notice itself: taking down or deleting any of what it names forgets it whole */
    public const string SUBJECT = 'transparency.publications';

    private const string GROUP_KEY = 'transparency.publications';

    /** Lines of a mail; the rest are counted */
    private const int MAX_LINES = 20;

    /** @var list<PublishedItemDTO>|null */
    private ?array $items = null;

    /**
     * @param  list<Publication>  $publications
     */
    public function __construct(
        public readonly string $noticeId,
        public readonly array $publications,
    ) {}

    /**
     * @param  list<Publication>  $publications
     * @return array{publications: list<array{thing: string, id: string}>}
     */
    public static function contentOf(array $publications): array
    {
        return ['publications' => array_map(static fn (Publication $publication): array => ['thing' => $publication->thing->value, 'id' => $publication->id], $publications)];
    }

    /**
     * @param  array<string, mixed>  $content  as contentOf() gave it
     */
    public static function fromContent(string $noticeId, array $content): self
    {
        $publications = [];

        foreach (is_array($content['publications'] ?? null) ? $content['publications'] : [] as $row) {
            if (is_array($row) && is_string($row['thing'] ?? null) && is_string($row['id'] ?? null)) {
                $publications[] = new Publication(AnnouncedThing::from($row['thing']), $row['id']);
            }
        }

        return new self($noticeId, $publications);
    }

    public function stillStands(): bool
    {
        // Asked again for each delivery, whatever an earlier one read
        $this->items = null;

        // Taken back while it was queued: what is left of it goes in another notice
        return AnnouncementModel::query()->where('notice_id', $this->noticeId)->exists() && $this->items() !== [];
    }

    public function mailCategory(): string
    {
        return TransparencyServiceProvider::MAIL_DOCUMENTS;
    }

    public function mailSubject(): MailSubjectDTO
    {
        return new MailSubjectDTO(self::SUBJECT, $this->noticeId, $this->title(), 'transparency::messages.notices.publications.subject_type');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $items = $this->items();
        $mail = $this->greeting($notifiable)
            ->subject($this->title())
            ->line(trans_choice('transparency::messages.notices.publications.mail.intro', count($items)));

        foreach (array_slice($items, 0, self::MAX_LINES) as $item) {
            // The kind too: the association may have written the name of the type
            $mail->line(LiteralMailLine::of(static fn (Closure $literal): string => '**'.$literal($item->kind).':** '.$literal($item->title)));
        }

        if (count($items) > self::MAX_LINES) {
            $mail->line(trans_choice('transparency::messages.notices.publications.mail.more', count($items) - self::MAX_LINES));
        }

        return $mail
            ->line(__('transparency::messages.notices.publications.mail.hint'))
            ->action(__('transparency::messages.notices.publications.mail.open'), url($this->destination()->of($this->readable())));
    }

    public function toSiteNotification(object $notifiable): ?SiteNotificationDTO
    {
        $items = $this->items();

        if ($items === []) {
            return null;
        }

        return new SiteNotificationDTO(
            title: $this->title(),
            url: $this->destination()->inTheBellOf($notifiable, $this->readable()),
            body: count($items) === 1 ? $items[0]->kind : $this->summary(),
            icon: 'file-text',
            groupKey: self::GROUP_KEY,
            groupedTitle: static fn (SiteNotificationGroupDTO $group): string => trans_choice('transparency::messages.notices.publications.grouped', $group->count),
        );
    }

    public function mailDigestLine(object $notifiable): ?MailDigestLineDTO
    {
        $items = $this->items();

        return $items === [] ? null : new MailDigestLineDTO(
            count($items) === 1 ? $items[0]->kind.': '.$items[0]->title : $this->title().': '.$this->summary(),
            url($this->destination()->of($this->readable())),
        );
    }

    /** «Nuevo en el portal de transparencia: Cuentas de 2026», or how many things there are */
    private function title(): string
    {
        $items = $this->items();

        return count($items) === 1
            ? (string) __('transparency::messages.notices.publications.one', ['title' => $items[0]->title])
            : trans_choice('transparency::messages.notices.publications.many', count($items));
    }

    /** «Acta de asamblea: Marzo · Presupuesto: 2027» */
    private function summary(): string
    {
        return implode(' · ', array_map(static fn (PublishedItemDTO $item): string => $item->kind.': '.$item->title, $this->items()));
    }

    private function destination(): PublicationDestination
    {
        return app(PublicationDestination::class);
    }

    /**
     * @return list<Publication> of those it names now
     */
    private function readable(): array
    {
        return array_map(static fn (PublishedItemDTO $item): Publication => $item->publication, $this->items());
    }

    /**
     * @return list<PublishedItemDTO>
     */
    private function items(): array
    {
        return $this->items ??= app(PublishedItemsInterface::class)->stillReadable($this->publications);
    }
}
