<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Notices;

use DateTimeImmutable;

/**
 * How long a notice to the members waits: every publication starts the wait again, so what is
 * published in a row goes in one notice, and it never lasts longer than MAX_MINUTES in all.
 */
final readonly class NoticeWait
{
    public const int MINUTES = 10;

    /** Counted from the first publication the notice carries */
    public const int MAX_MINUTES = 60;

    private function __construct(
        public DateTimeImmutable $startedAt,
        public DateTimeImmutable $dueAt,
    ) {}

    /**
     * @param  DateTimeImmutable|null  $startedAt  when the wait already running began; null when none is
     */
    public static function from(DateTimeImmutable $now, ?DateTimeImmutable $startedAt): self
    {
        $end = $startedAt?->modify('+'.self::MAX_MINUTES.' minutes');

        // None running, or one whose job was lost: what it left behind goes with this one
        if (! $startedAt instanceof DateTimeImmutable || $end <= $now) {
            return new self($now, $now->modify('+'.self::MINUTES.' minutes'));
        }

        return new self($startedAt, min($now->modify('+'.self::MINUTES.' minutes'), $end));
    }
}
