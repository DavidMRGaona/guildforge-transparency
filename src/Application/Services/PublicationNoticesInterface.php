<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Domain\Notices\Publication;

/**
 * Telling the members about what is published for them: each document and each version of the rules
 * once, ten minutes after the last thing published, all in one notice (NoticeWait). Called inside
 * the transaction of the save it is about, so a rolled back one tells nothing.
 */
interface PublicationNoticesInterface
{
    /**
     * Something became readable by the members. Nothing happens when they were told of it before,
     * nor while impersonating.
     *
     * @param  bool  $silently  it counts as told, and nobody is
     */
    public function published(Publication $publication, bool $silently = false): void;

    /**
     * Something stops being readable without being deleted (unpublished, a proposal withdrawn): the
     * notice that named it goes, from the bell and from the daily digests still to be sent. When it
     * is recent (NoticeLimits::GIVE_UP_HOURS), whatever else it named is told in a new one, and this
     * when it is published again; when it is older, nothing of it is told again.
     */
    public function takenDown(Publication $publication): void;

    /**
     * Something is deleted: the notices that named it go as in takenDown(), and nothing remembers it.
     */
    public function forget(Publication ...$publications): void;
}
