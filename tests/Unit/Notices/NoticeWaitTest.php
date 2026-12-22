<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Unit\Notices;

use DateTimeImmutable;
use Modules\Transparency\Domain\Notices\NoticeWait;
use PHPUnit\Framework\TestCase;

/**
 * How long a notice to the members waits: ten minutes after the last publication, an hour at most
 * after the first.
 */
final class NoticeWaitTest extends TestCase
{
    public function test_the_first_publication_waits_ten_minutes(): void
    {
        $wait = NoticeWait::from($this->at('10:00:00'), null);

        $this->assertEquals($this->at('10:00:00'), $wait->startedAt);
        $this->assertEquals($this->at('10:10:00'), $wait->dueAt);
    }

    public function test_every_publication_starts_the_ten_minutes_again(): void
    {
        $wait = NoticeWait::from($this->at('10:09:59'), $this->at('10:00:00'));

        $this->assertEquals($this->at('10:00:00'), $wait->startedAt);
        $this->assertEquals($this->at('10:19:59'), $wait->dueAt);
    }

    public function test_publishing_without_a_pause_never_puts_it_off_beyond_an_hour(): void
    {
        $this->assertEquals($this->at('11:00:00'), NoticeWait::from($this->at('10:50:00'), $this->at('10:00:00'))->dueAt);
        $this->assertEquals($this->at('11:00:00'), NoticeWait::from($this->at('10:59:59'), $this->at('10:00:00'))->dueAt);
    }

    public function test_a_wait_that_should_have_ended_already_starts_afresh(): void
    {
        // Its job was lost: the next publication carries what was left behind
        $wait = NoticeWait::from($this->at('11:00:00'), $this->at('10:00:00'));

        $this->assertEquals($this->at('11:00:00'), $wait->startedAt);
        $this->assertEquals($this->at('11:10:00'), $wait->dueAt);
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2027-02-01T'.$time.'+00:00');
    }
}
