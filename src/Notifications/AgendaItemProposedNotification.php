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
use Illuminate\Support\Str;
use Modules\Transparency\Application\Authorization\TransparencyPermissions;
use Modules\Transparency\Domain\Enums\ProposalStatus;
use Modules\Transparency\Filament\Resources\AgendaProposalResource;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;
use Modules\Transparency\TransparencyServiceProvider;

/**
 * Tells whoever manages the portal that a member proposes an item for an agenda. It names the item
 * and the member's public name (never the account's name or email) and links to the panel, where the
 * reason is read. Queued after the commit; it carries plain values and checks, when it is delivered,
 * that the proposal is still there and still waiting. Encrypted in the queue: erasing an account
 * reaches neither the queue nor its failed jobs.
 */
final class AgendaItemProposedNotification extends Notification implements HasMailCategory, HasMailSubject, HasSiteNotification, ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** Characters of the item in the bell, whose titles are cut: with a name, the sentence still ends */
    public const int BELL_POINT_LENGTH = 70;

    public function __construct(
        private readonly string $proposalId,
        private readonly string $authorId,
        private readonly string $authorName,
        private readonly string $point,
    ) {
        $this->afterCommit();
    }

    public static function forProposal(AgendaProposalModel $proposal): self
    {
        $proposal->loadMissing('proposer');
        $name = $proposal->proposer?->display_name;

        return new self(
            $proposal->id,
            $proposal->user_id,
            PublicName::isMissing($name) ? (string) __('transparency::messages.proposals.notices.a_member') : (string) $name,
            $proposal->point,
        );
    }

    /**
     * A proposal is one subject: its notices are marked read when somebody closes it, forgotten when
     * it goes, and the board can mute them one by one.
     */
    public function mailSubject(): MailSubjectDTO
    {
        return new MailSubjectDTO(
            TransparencyServiceProvider::SUBJECT_PROPOSAL,
            $this->proposalId,
            $this->point,
            'transparency::messages.proposals.subject_type',
        );
    }

    /**
     * Applies to the mail and to the bell alike: the proposal is still there and waiting, and the
     * person still manages the portal (a role may have changed while it waited in the queue).
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        if (app(ImpersonationContextInterface::class)->isActive()) {
            return false;
        }

        if (! AgendaProposalModel::query()->whereKey($this->proposalId)->where('status', ProposalStatus::Pending->value)->exists()) {
            return false;
        }

        return $notifiable instanceof UserModel
            && app(AuthorizationServiceInterface::class)->can($notifiable, TransparencyPermissions::MANAGE);
    }

    public function mailCategory(): string
    {
        return TransparencyServiceProvider::MAIL_PROPOSALS;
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

        return LiteralMailLine::greeting(new MailMessage, 'transparency::messages.notices.greeting', ['name' => $name])
            ->subject(__('transparency::messages.proposals.notices.proposed.mail.subject'))
            ->line(LiteralMailLine::translated('transparency::messages.proposals.notices.proposed.mail.body', [
                'member' => $this->authorName,
                'point' => $this->point,
            ]))
            ->line(__('transparency::messages.proposals.notices.proposed.mail.hint'))
            ->action(__('transparency::messages.proposals.notices.proposed.mail.action'), $this->url(absolute: true));
    }

    public function toSiteNotification(object $notifiable): SiteNotificationDTO
    {
        return new SiteNotificationDTO(
            title: __('transparency::messages.proposals.notices.proposed.notice', [
                'member' => $this->authorName,
                'point' => Str::limit($this->point, self::BELL_POINT_LENGTH, '…'),
            ]),
            url: $this->url(absolute: false),
            icon: 'clipboard-list',
            groupKey: 'transparency.proposal:'.$this->proposalId,
            // Names the member: forgotten when that account is anonymized
            actorId: $this->authorId,
        );
    }

    private function url(bool $absolute): string
    {
        return AgendaProposalResource::getUrl('index', isAbsolute: $absolute, panel: 'admin');
    }
}
