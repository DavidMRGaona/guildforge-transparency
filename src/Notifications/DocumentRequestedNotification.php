<?php

declare(strict_types=1);

namespace Modules\Transparency\Notifications;

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Impersonation\Services\ImpersonationContextInterface;
use App\Application\Mail\Contracts\HasMailCategory;
use App\Application\Mail\Contracts\HasMailSubject;
use App\Application\Mail\DTOs\MailSubjectDTO;
use App\Application\SiteNotifications\Contracts\HasSiteNotification;
use App\Application\SiteNotifications\DTOs\SiteNotificationDTO;
use App\Domain\Profiles\PublicName;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use App\Notifications\Support\LiteralMailLine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Domain\Enums\RequestStatus;
use Modules\Transparency\Filament\Resources\DocumentRequestResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\DocumentRequestModel;
use Modules\Transparency\TransparencyServiceProvider;

/**
 * Tells whoever manages the portal that a member asked the board for something. It names what is
 * needed and the member's public name (never the account's name or email) and links to the panel; the
 * details the member gave, if any, are read there. Queued after the commit; it carries plain values and
 * checks, when the bell notice is delivered, that the request is still there and still waiting.
 * Encrypted in the queue: erasing an account reaches neither the queue nor its failed jobs.
 */
final class DocumentRequestedNotification extends Notification implements HasMailCategory, HasMailSubject, HasSiteNotification, ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $requestId,
        private readonly string $requesterId,
        private readonly string $requesterName,
        private readonly string $document,
    ) {
        $this->afterCommit();
    }

    public static function forRequest(DocumentRequestModel $request): self
    {
        $request->loadMissing('requester');
        $name = $request->requester?->display_name;

        return new self(
            $request->id,
            $request->user_id,
            PublicName::isMissing($name) ? (string) __('transparency::messages.requests.notices.a_member') : (string) $name,
            $request->document,
        );
    }

    /**
     * A request is one subject: its notices are marked read when somebody closes it, forgotten when
     * it goes, and the board can mute them one by one.
     */
    public function mailSubject(): MailSubjectDTO
    {
        return new MailSubjectDTO(
            TransparencyServiceProvider::SUBJECT_REQUEST,
            $this->requestId,
            $this->document,
            'transparency::messages.requests.subject_type',
        );
    }

    /**
     * Applies to the mail and to the bell alike: the request is still there and waiting, and the
     * person still manages the portal (a role may have changed while it waited in the queue).
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        if (app(ImpersonationContextInterface::class)->isActive()) {
            return false;
        }

        if (! DocumentRequestModel::query()->whereKey($this->requestId)->where('status', RequestStatus::Pending->value)->exists()) {
            return false;
        }

        return $notifiable instanceof UserModel
            && app(AuthorizationServiceInterface::class)->can($notifiable, TransparencyPermissions::MANAGE);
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
            'transparency::messages.requests.notices.requested.mail.greeting',
            ['name' => $name],
        );

        return $mail
            ->subject(__('transparency::messages.requests.notices.requested.mail.subject'))
            ->line(LiteralMailLine::translated('transparency::messages.requests.notices.requested.mail.body', [
                'member' => $this->requesterName,
                'document' => $this->document,
            ]))
            ->line(__('transparency::messages.requests.notices.requested.mail.hint'))
            ->action(__('transparency::messages.requests.notices.requested.mail.action'), $this->url(absolute: true));
    }

    public function toSiteNotification(object $notifiable): SiteNotificationDTO
    {
        return new SiteNotificationDTO(
            title: __('transparency::messages.requests.notices.requested.notice', [
                'member' => $this->requesterName,
                'document' => $this->document,
            ]),
            url: $this->url(absolute: false),
            icon: 'file-text',
            groupKey: 'transparency.request:'.$this->requestId,
            // Names the member: forgotten when that account is anonymized
            actorId: $this->requesterId,
        );
    }

    private function url(bool $absolute): string
    {
        return DocumentRequestResource::getUrl('index', isAbsolute: $absolute, panel: 'admin');
    }
}
