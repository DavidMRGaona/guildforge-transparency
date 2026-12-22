<?php

declare(strict_types=1);

namespace Modules\Transparency\Notifications;

use App\Application\Mail\DTOs\MailSubjectDTO;
use App\Application\Services\TimezoneServiceInterface;
use App\Application\SiteNotifications\DTOs\SiteNotificationDTO;
use App\Notifications\Support\LiteralMailLine;
use Closure;
use DateTimeImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use InvalidArgumentException;
use Modules\Transparency\Application\Services\PortalSettingsInterface;
use Modules\Transparency\Application\Support\SecondCallText;
use Modules\Transparency\Domain\Enums\AssemblyKind;
use Modules\Transparency\Domain\Enums\AssemblyNoticeKind;
use Modules\Transparency\Domain\Enums\AssemblyPlanField;
use Modules\Transparency\Domain\Enums\AssemblyStatus;
use Modules\Transparency\Domain\Enums\PortalBlock;
use Modules\Transparency\Domain\Notices\ToldAssembly;
use Modules\Transparency\Infrastructure\Persistence\Eloquent\Models\AssemblyModel;
use Modules\Transparency\TransparencyServiceProvider;

/**
 * Tells the members that an assembly was called, changed or cancelled: its kind, date, second call
 * if it has one and place, and what changed. It carries what members knew; how the assembly is now
 * is read when it is delivered, so one that arrives late never gives an old date. The link to
 * attend online never travels in it, only that there is one or that it changed: it is read in the
 * portal. The mail says it does not replace the call the statutes require.
 */
final class AssemblyNotification extends MemberNotification
{
    /** Mail subject type of an assembly: whoever mutes one hears no more of it */
    public const string SUBJECT = 'transparency.assembly';

    /** The assembly now; null when it is not called, and always for a cancelled one */
    private ?ToldAssembly $now = null;

    /**
     * @param  ToldAssembly|null  $known  what members knew, when it changed or was cancelled
     * @param  bool  $linkReplaced  whether the link to attend online was another one then
     */
    public function __construct(
        public readonly string $assemblyId,
        public readonly AssemblyNoticeKind $kind,
        public readonly ?ToldAssembly $known = null,
        public readonly bool $linkReplaced = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function content(): array
    {
        return [
            'assembly_id' => $this->assemblyId,
            'kind' => $this->kind->value,
            'link_replaced' => $this->linkReplaced,
            'known' => $this->known instanceof ToldAssembly ? [
                'kind' => $this->known->kind->value,
                'held_at' => $this->known->heldAt->format(DATE_ATOM),
                'second_call_at' => $this->known->secondCallAt?->format(DATE_ATOM),
                'place' => $this->known->place,
                'online' => $this->known->online,
            ] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $content  as content() gave it; one kept before there were second
     *                                         calls has no such key
     */
    public static function fromContent(array $content): self
    {
        $known = $content['known'] ?? null;

        return new self(
            self::string($content, 'assembly_id'),
            AssemblyNoticeKind::from(self::string($content, 'kind')),
            is_array($known) ? new ToldAssembly(
                AssemblyKind::from(self::string($known, 'kind')),
                new DateTimeImmutable(self::string($known, 'held_at')),
                isset($known['second_call_at']) ? new DateTimeImmutable(self::string($known, 'second_call_at')) : null,
                is_string($known['place'] ?? null) ? $known['place'] : null,
                ($known['online'] ?? null) === true,
            ) : null,
            ($content['link_replaced'] ?? null) === true,
        );
    }

    public function stillStands(): bool
    {
        $assembly = AssemblyModel::query()->whereKey($this->assemblyId)->where('status', AssemblyStatus::Called->value)->first();
        $this->now = $this->kind === AssemblyNoticeKind::Cancelled ? null : $assembly?->plan()->told();
        $told = $this->told();

        if (! $told instanceof ToldAssembly || $this->isTooLate($told) || ! app(PortalSettingsInterface::class)->shows(PortalBlock::Assembly)) {
            return false;
        }

        return match ($this->kind) {
            AssemblyNoticeKind::Called => true,
            // Put back as members knew it: there is no change any more
            AssemblyNoticeKind::Changed => $this->changes() !== [],
            // Called again meanwhile, its cancellation no longer stands
            AssemblyNoticeKind::Cancelled => ! $assembly instanceof AssemblyModel,
        };
    }

    /** As when it was sent (AssemblyNews::between()) */
    private function isTooLate(ToldAssembly $told): bool
    {
        $now = now()->toDateTimeImmutable();

        return $this->kind === AssemblyNoticeKind::Changed && $this->known instanceof ToldAssembly
            ? $told->isPastSince($this->known, $now)
            : $told->isPast($now);
    }

    public function mailCategory(): string
    {
        return TransparencyServiceProvider::MAIL_ASSEMBLIES;
    }

    public function mailSubject(): ?MailSubjectDTO
    {
        return $this->told() instanceof ToldAssembly ? new MailSubjectDTO(self::SUBJECT, $this->assemblyId, $this->name(), 'transparency::messages.notices.assemblies.subject_type') : null;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->greeting($notifiable)
            ->subject($this->title())
            ->line($this->text('intro.'.$this->kind->value))
            ->line('**'.$this->text('kind').':** '.$this->told()?->kind->title());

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

    public function toSiteNotification(object $notifiable): ?SiteNotificationDTO
    {
        if (! $this->told() instanceof ToldAssembly) {
            return null;
        }

        $details = array_map(
            static fn (array $detail): string => $detail[0].': '.$detail[1](static fn (string|int|float $value): string => (string) $value),
            $this->details($this->kind === AssemblyNoticeKind::Changed ? $this->changes() : AssemblyPlanField::cases()),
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
        $told = $this->told();

        return $told instanceof ToldAssembly
            ? $this->text('name', ['title' => $told->kind->title(), 'date' => $this->when($told)])
            : $this->text('subject_type');
    }

    /** The assembly it names: how it is now, or how members knew it when it is cancelled */
    private function told(): ?ToldAssembly
    {
        return $this->kind === AssemblyNoticeKind::Cancelled ? $this->known : $this->now;
    }

    /**
     * @return list<AssemblyPlanField>
     */
    private function changes(): array
    {
        return $this->kind === AssemblyNoticeKind::Changed && $this->known instanceof ToldAssembly && $this->now instanceof ToldAssembly
            ? $this->now->changesFrom($this->known, $this->linkReplaced)
            : [];
    }

    /**
     * The date, the second call, the place and the link, in that order: what each one was and is when
     * it changed, and what it is when it did not (the link then says nothing: the place tells there is
     * one; nor does a second call there is not). Each is a label and what writes its value, which
     * passes through the closure whatever people wrote.
     *
     * @param  list<AssemblyPlanField>  $fields
     * @return list<array{0: string, 1: Closure(Closure(string|int|float): string): string}>
     */
    private function details(array $fields): array
    {
        $told = $this->told();

        if (! $told instanceof ToldAssembly) {
            return [];
        }

        $changes = $this->changes();
        $details = [];

        foreach ($fields as $field) {
            $was = in_array($field, $changes, true) ? $this->known : null;

            if ($field === AssemblyPlanField::HeldAt) {
                $details[] = [$this->text('held_at'), fn (Closure $literal): string => $this->change($was, $told, $this->when(...))];
            } elseif ($field === AssemblyPlanField::SecondCallAt) {
                if ($was instanceof ToldAssembly || $told->secondCallAt instanceof DateTimeImmutable) {
                    $details[] = [$this->text('second_call_at'), fn (Closure $literal): string => $this->secondCall($was, $told)];
                }
            } elseif ($field === AssemblyPlanField::Place) {
                $details[] = [$this->text('place'), fn (Closure $literal): string => $this->change($was, $told, fn (ToldAssembly $assembly): string => $this->place($assembly, $literal))
                    .($this->kind !== AssemblyNoticeKind::Changed && $told->place !== null && $told->online ? $this->text('online_too') : '')];
            } elseif ($was instanceof ToldAssembly) {
                $details[] = [$this->text('link'), fn (Closure $literal): string => $this->text('link_changes.'.match (true) {
                    ! $was->online => 'added',
                    ! $told->online => 'removed',
                    default => 'replaced',
                })];
            }
        }

        return $details;
    }

    /**
     * «Local social → Biblioteca», or only what it is when it did not change
     *
     * @param  Closure(ToldAssembly): string  $write
     */
    private function change(?ToldAssembly $was, ToldAssembly $is, Closure $write): string
    {
        return $was instanceof ToldAssembly ? $this->text('change', ['before' => $write($was), 'after' => $write($is)]) : $write($is);
    }

    /** In the display zone */
    private function when(ToldAssembly $assembly): string
    {
        return app(TimezoneServiceInterface::class)->format($assembly->heldAt);
    }

    /**
     * Of one that changed, both say their date as soon as one of them needs it, or they are on
     * different days: «19:30 → 19:30» would say nothing of an assembly put off whole.
     */
    private function secondCall(?ToldAssembly $was, ToldAssembly $is): string
    {
        $beside = [];

        foreach ([$was, $is] as $assembly) {
            if ($assembly?->secondCallAt instanceof DateTimeImmutable) {
                $beside[] = $assembly->heldAt;
                $beside[] = $assembly->secondCallAt;
            }
        }

        return $this->change($was, $is, fn (ToldAssembly $assembly): string => $assembly->secondCallAt instanceof DateTimeImmutable
            ? app(SecondCallText::class)->write($assembly->secondCallAt, ...$beside)
            : $this->text('no_second_call'));
    }

    /**
     * @param  Closure(string|int|float): string  $literal
     */
    private function place(ToldAssembly $assembly, Closure $literal): string
    {
        return $assembly->place !== null ? $literal($assembly->place) : $this->text('online');
    }

    /**
     * @param  array<array-key, mixed>  $content
     */
    private static function string(array $content, string $key): string
    {
        $value = $content[$key] ?? null;

        return is_string($value) ? $value : throw new InvalidArgumentException('Malformed notice content: '.$key);
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function text(string $key, array $replace = []): string
    {
        return (string) __('transparency::messages.notices.assemblies.'.$key, $replace);
    }
}
