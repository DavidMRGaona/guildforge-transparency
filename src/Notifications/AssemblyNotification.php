<?php

declare(strict_types=1);

namespace Modules\Transparency\Notifications;

use App\Application\Mail\DTOs\MailSubjectDTO;
use App\Application\Services\TimezoneServiceInterface;
use App\Application\SiteNotifications\DTOs\SiteNotificationDTO;
use App\Notifications\Support\LiteralMailLine;
use Closure;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Domain\Enums\AssemblyNoticeKind;
use Modules\Transparency\Domain\Enums\AssemblyPlanField;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Notices\AssemblyPlan;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\TransparencyServiceProvider;

/**
 * Tells the members that an assembly was called, changed or cancelled: its kind, date and place,
 * and what changed. The link to attend online never travels in it, only that there is one or that
 * it changed: it is read in the portal. The mail says it does not replace the call the statutes
 * require.
 */
final class AssemblyNotification extends MemberNotification
{
    /** Mail subject type of an assembly: whoever mutes one hears no more of it */
    public const string SUBJECT = 'transparency.assembly';

    /**
     * @param  AssemblyPlan  $plan  the assembly it names
     * @param  AssemblyPlan|null  $before  what members knew, when it changed
     */
    public function __construct(
        public readonly string $assemblyId,
        public readonly AssemblyNoticeKind $kind,
        public readonly AssemblyPlan $plan,
        public readonly ?AssemblyPlan $before = null,
    ) {}

    protected function stillStands(): bool
    {
        if ($this->plan->isPast(now()->toDateTimeImmutable()) || ! app(PortalSettingsInterface::class)->shows(PortalBlock::Assembly)) {
            return false;
        }

        $called = AssemblyModel::query()->whereKey($this->assemblyId)->where('status', AssemblyStatus::Called->value)->exists();

        // Called again meanwhile, its cancellation no longer stands; and the other way round
        return $this->kind === AssemblyNoticeKind::Cancelled ? ! $called : $called;
    }

    public function mailCategory(): string
    {
        return TransparencyServiceProvider::MAIL_ASSEMBLIES;
    }

    public function mailSubject(): MailSubjectDTO
    {
        return new MailSubjectDTO(self::SUBJECT, $this->assemblyId, $this->name(), 'transparency::messages.notices.assemblies.subject_type');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->greeting($notifiable)
            ->subject($this->title())
            ->line($this->text('intro.'.$this->kind->value))
            ->line('**'.$this->text('kind').':** '.$this->plan->kind->title());

        foreach ($this->details(AssemblyPlanField::cases()) as [$label, $write]) {
            $mail->line(LiteralMailLine::of(static fn (Closure $literal): string => '**'.$label.':** '.$write($literal)));
        }

        if ($this->kind !== AssemblyNoticeKind::Cancelled) {
            $mail->line($this->text('hint'));
        }

        return $mail
            ->line($this->text('not_the_call'))
            ->action(__('transparency::messages.notices.open'), route('transparency.index'));
    }

    public function toSiteNotification(object $notifiable): SiteNotificationDTO
    {
        $details = array_map(
            static fn (array $detail): string => $detail[0].': '.$detail[1](static fn (string|int|float $value): string => (string) $value),
            $this->details($this->before instanceof AssemblyPlan ? $this->plan->changesFrom($this->before) : AssemblyPlanField::cases()),
        );

        return new SiteNotificationDTO(
            title: $this->title(),
            url: route('transparency.index', absolute: false),
            body: $this->kind === AssemblyNoticeKind::Cancelled ? null : implode(' · ', $details),
            icon: 'calendar-days',
            groupKey: self::SUBJECT.':'.$this->assemblyId,
        );
    }

    /** «Convocada: asamblea general ordinaria del 01/03/2027 19:00» */
    private function title(): string
    {
        return $this->text('title.'.$this->kind->value, ['assembly' => mb_lcfirst($this->name())]);
    }

    private function name(): string
    {
        return $this->text('name', ['title' => $this->plan->kind->title(), 'date' => $this->when($this->plan)]);
    }

    /**
     * The date, the place and the link, in that order: what each one was and is when it changed, and
     * what it is when it did not (the link then says nothing: the place tells there is one). Each is
     * a label and what writes its value, which passes through the closure whatever people wrote.
     *
     * @param  list<AssemblyPlanField>  $fields
     * @return list<array{0: string, 1: Closure(Closure(string|int|float): string): string}>
     */
    private function details(array $fields): array
    {
        $before = $this->before;
        $changes = $before instanceof AssemblyPlan ? $this->plan->changesFrom($before) : [];
        $details = [];

        foreach ($fields as $field) {
            $was = in_array($field, $changes, true) ? $before : null;

            if ($field === AssemblyPlanField::HeldAt) {
                $details[] = [$this->text('held_at'), fn (Closure $literal): string => $this->change($was, fn (AssemblyPlan $plan): string => $this->when($plan))];
            } elseif ($field === AssemblyPlanField::Place) {
                $details[] = [$this->text('place'), fn (Closure $literal): string => $this->change($was, fn (AssemblyPlan $plan): string => $this->place($plan, $literal))
                    .(! $before instanceof AssemblyPlan && $this->plan->place !== null && $this->plan->onlineUrl !== null ? $this->text('online_too') : '')];
            } elseif ($was instanceof AssemblyPlan) {
                $details[] = [$this->text('link'), fn (Closure $literal): string => $this->text('link_changes.'.match (true) {
                    $was->onlineUrl === null => 'added',
                    $this->plan->onlineUrl === null => 'removed',
                    default => 'replaced',
                })];
            }
        }

        return $details;
    }

    /**
     * «Local social → Biblioteca», or only what it is when it did not change
     *
     * @param  Closure(AssemblyPlan): string  $write
     */
    private function change(?AssemblyPlan $was, Closure $write): string
    {
        return $was instanceof AssemblyPlan
            ? $this->text('change', ['before' => $write($was), 'after' => $write($this->plan)])
            : $write($this->plan);
    }

    /** In the display zone */
    private function when(AssemblyPlan $plan): string
    {
        return app(TimezoneServiceInterface::class)->format($plan->heldAt);
    }

    /**
     * @param  Closure(string|int|float): string  $literal
     */
    private function place(AssemblyPlan $plan, Closure $literal): string
    {
        return $plan->place !== null ? $literal($plan->place) : $this->text('online');
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function text(string $key, array $replace = []): string
    {
        return (string) __('transparency::messages.notices.assemblies.'.$key, $replace);
    }
}
