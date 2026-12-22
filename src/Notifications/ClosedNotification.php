<?php

declare(strict_types=1);

namespace Modules\Transparency\Notifications;

use App\Application\Mail\Contracts\HasMailCategory;
use App\Application\Mail\DTOs\MailCategoryDTO;
use App\Application\Mail\Services\MailCategoryRegistryInterface;
use App\Application\Mail\Services\MailPreferenceServiceInterface;
use App\Application\SiteNotifications\Contracts\HasSiteNotification;
use App\Application\SiteNotifications\DTOs\SiteNotificationDTO;
use App\Notifications\Support\LiteralMailLine;
use Closure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Stringable;

/**
 * Tells somebody that the board closed what they sent from the portal, with a written answer.
 *
 * A member reads the answer in the portal, so the notice only links to it. Whoever is no longer a
 * member when it is delivered cannot open the portal: their mail brings the answer, and their bell
 * says so. The answer is read then, never kept in the queue, and no file is ever attached.
 *
 * Queued after the commit and encrypted: it carries what somebody wrote, and erasing an account does
 * not reach the queue nor its failed jobs.
 */
abstract class ClosedNotification extends Notification implements HasMailCategory, HasSiteNotification, ShouldBeEncrypted, ShouldQueue
{
    use ChecksTheAccountAtDelivery;
    use Queueable;

    /**
     * The board's answer when the account cannot read it in the portal, null when it can. Set by
     * shouldSend(), on the copy of the notice that one delivery uses.
     */
    private ?string $answerToBring = null;

    /**
     * The answer stored now, empty when there is none; null once what it answers is gone (an
     * anonymized account loses it)
     */
    abstract protected function answer(): ?string;

    abstract protected function subject(): string;

    /** What was closed and how it ended */
    abstract protected function outcomeLine(): string|Stringable;

    /** Where a member reads the answer */
    abstract protected function memberHint(): string;

    /** Before the answer itself, for whoever cannot open the portal */
    abstract protected function formerMemberHint(): string;

    abstract protected function bellTitle(): string;

    abstract protected function bellIcon(): string;

    final public function shouldSend(object $notifiable, string $channel): bool
    {
        if (! $this->mayBeTold($notifiable)) {
            return false;
        }

        $answer = $this->answer();

        if ($answer === null) {
            return false;
        }

        $this->answerToBring = $this->isMember($notifiable) ? null : $answer;

        return true;
    }

    /**
     * @return list<string>
     */
    final public function via(object $notifiable): array
    {
        return ['mail', HasSiteNotification::CHANNEL];
    }

    final public function toMail(object $notifiable): MailMessage
    {
        $mail = LiteralMailLine::greeting(new MailMessage, 'transparency::messages.notices.greeting', [
            'name' => is_string($notifiable->name ?? null) ? $notifiable->name : '',
        ])
            ->subject($this->subject())
            ->line($this->outcomeLine());

        if ($this->answerToBring === null) {
            return $mail
                ->line($this->memberHint())
                ->action(__('transparency::messages.notices.open'), route('transparency.index'));
        }

        $mail->line($this->formerMemberHint());

        // A mail line is a paragraph, and joins the lines of its text: one each keeps them apart
        foreach (explode("\n", $this->answerToBring) as $line) {
            if (trim($line) !== '') {
                $mail->line(LiteralMailLine::of(static fn (Closure $literal): string => $literal($line)));
            }
        }

        return $mail;
    }

    final public function toSiteNotification(object $notifiable): SiteNotificationDTO
    {
        if ($this->answerToBring === null) {
            return new SiteNotificationDTO(
                title: $this->bellTitle(),
                url: route('transparency.index', absolute: false),
                icon: $this->bellIcon(),
            );
        }

        return new SiteNotificationDTO(
            title: $this->bellTitle(),
            // A notice always leads somewhere: to the notices themselves, a page of anybody signed in
            url: route('site-notifications.index', absolute: false),
            body: __('transparency::messages.notices.former_member.'.($this->isMailed($notifiable) ? 'bell' : 'bell_without_mail')),
            icon: $this->bellIcon(),
        );
    }

    private function isMailed(object $notifiable): bool
    {
        $category = app(MailCategoryRegistryInterface::class)->find($this->mailCategory());

        return ! $category instanceof MailCategoryDTO
            || app(MailPreferenceServiceInterface::class)->receives($notifiable, $category);
    }
}
