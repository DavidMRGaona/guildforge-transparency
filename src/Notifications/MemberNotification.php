<?php

declare(strict_types=1);

namespace Modules\Transparency\Notifications;

use App\Application\Mail\Contracts\HasMailCategory;
use App\Application\Mail\Contracts\HasMailSubject;
use App\Application\SiteNotifications\Contracts\HasSiteNotification;
use App\Notifications\Support\LiteralMailLine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A notice to the members, by mail and in the bell. It may wait in the queue after it was sent, so
 * each delivery asks again whether the person is still a member and what it tells still stands. When
 * the core cannot say who is a member the check throws, and the queue tries that delivery again.
 */
abstract class MemberNotification extends Notification implements HasMailCategory, HasMailSubject, HasSiteNotification, ShouldQueue
{
    use ChecksTheAccountAtDelivery;
    use Queueable;

    /**
     * What it tells still stands now: members would find it in the portal. Read again on each call.
     */
    abstract public function stillStands(): bool;

    final public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->mayBeTold($notifiable) && $this->stillStands() && $this->isMember($notifiable);
    }

    /**
     * @return list<string>
     */
    final public function via(object $notifiable): array
    {
        return ['mail', HasSiteNotification::CHANNEL];
    }

    protected function greeting(object $notifiable): MailMessage
    {
        return LiteralMailLine::greeting(new MailMessage, 'transparency::messages.notices.greeting', [
            'name' => is_string($notifiable->name ?? null) ? $notifiable->name : '',
        ]);
    }
}
