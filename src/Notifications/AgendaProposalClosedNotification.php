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
use Illuminate\Support\Str;
use Modules\Transparency\Domain\Enums\ProposalStatus;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AgendaProposalModel;
use Modules\Transparency\TransparencyServiceProvider;

/**
 * Tells a member that the board closed their proposal for the agenda. It names the item and how it
 * ended and links to the portal, where the written answer is read: the answer itself never travels.
 * Queued after the commit and encrypted: it carries what somebody wrote, and erasing an account does
 * not reach the queue nor its failed jobs.
 */
final class AgendaProposalClosedNotification extends Notification implements HasMailCategory, HasSiteNotification, ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $proposalId,
        private readonly string $point,
        private readonly bool $accepted,
    ) {
        $this->afterCommit();
    }

    public static function forProposal(AgendaProposalModel $proposal): self
    {
        return new self($proposal->id, $proposal->point, $proposal->status === ProposalStatus::Accepted);
    }

    /**
     * Applies to the mail and to the bell alike: the proposal is still there (an anonymized account
     * loses them) and nobody is impersonating.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return ! app(ImpersonationContextInterface::class)->isActive()
            && AgendaProposalModel::query()->whereKey($this->proposalId)->exists();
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
            ->subject(__('transparency::messages.proposals.notices.closed.mail.subject'))
            ->line(LiteralMailLine::translated('transparency::messages.proposals.notices.closed.mail.body_'.$this->outcome(), [
                'point' => $this->point,
            ]))
            ->line(__('transparency::messages.proposals.notices.closed.mail.hint'))
            ->action(__('transparency::messages.notices.open'), route('transparency.index'));
    }

    public function toSiteNotification(object $notifiable): SiteNotificationDTO
    {
        return new SiteNotificationDTO(
            title: __('transparency::messages.proposals.notices.closed.notice_'.$this->outcome(), [
                'point' => Str::limit($this->point, AgendaItemProposedNotification::BELL_POINT_LENGTH, '…'),
            ]),
            url: route('transparency.index', absolute: false),
            icon: 'clipboard-list',
        );
    }

    private function outcome(): string
    {
        return ($this->accepted ? ProposalStatus::Accepted : ProposalStatus::Rejected)->value;
    }
}
