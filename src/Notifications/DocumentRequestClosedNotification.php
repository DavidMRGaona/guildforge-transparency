<?php

declare(strict_types=1);

namespace Modules\Transparency\Notifications;

use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Application\Mail\Contracts\HasMailCategory;
use App\Application\SiteNotifications\Contracts\HasSiteNotification;
use App\Application\SiteNotifications\DTOs\SiteNotificationDTO;
use App\Notifications\Support\LiteralMailLine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Transparency\Domain\Enums\RequestStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\TransparencyServiceProvider;

/**
 * Tells a member that the board closed their request. It names the document and how it ended and
 * links to the portal, where the written answer is read: the answer itself never travels by mail,
 * and no file is ever attached. Queued after the commit and encrypted: it carries what somebody
 * asked for, and erasing an account does not reach the queue nor its failed jobs.
 */
final class DocumentRequestClosedNotification extends Notification implements HasMailCategory, HasSiteNotification, ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $requestId,
        private readonly string $document,
        private readonly string $outcome,
    ) {
        $this->afterCommit();
    }

    public static function forRequest(DocumentRequestModel $request): self
    {
        return new self($request->id, $request->document, $request->status->value);
    }

    /**
     * Applies to the mail and to the bell alike: the request is still there (an anonymized
     * account loses them) and nobody is impersonating.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return ! app(ImpersonationContextInterface::class)->isActive()
            && DocumentRequestModel::query()->whereKey($this->requestId)->exists();
    }

    public function mailCategory(): string
    {
        return TransparencyServiceProvider::MAIL_REQUESTS;
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', HasSiteNotification::CHANNEL];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = is_string($notifiable->name ?? null) ? $notifiable->name : '';

        $mail = LiteralMailLine::greeting(
            new MailMessage,
            'transparency::messages.requests.notices.closed.mail.greeting',
            ['name' => $name],
        );

        return $mail
            ->subject(__('transparency::messages.requests.notices.closed.mail.subject'))
            ->line(LiteralMailLine::translated('transparency::messages.requests.notices.closed.mail.body_'.$this->outcomeKey(), [
                'document' => $this->document,
            ]))
            ->line(__('transparency::messages.requests.notices.closed.mail.hint'))
            ->action(__('transparency::messages.requests.notices.closed.mail.action'), route('transparency.index'));
    }

    public function toSiteNotification(object $notifiable): SiteNotificationDTO
    {
        return new SiteNotificationDTO(
            title: __('transparency::messages.requests.notices.closed.notice_'.$this->outcomeKey(), ['document' => $this->document]),
            url: route('transparency.index', absolute: false),
            icon: 'file-text',
        );
    }

    private function outcomeKey(): string
    {
        return RequestStatus::tryFrom($this->outcome) === RequestStatus::Rejected ? 'rejected' : 'granted';
    }
}
