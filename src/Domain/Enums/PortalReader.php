<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * Who is looking at the portal, decided on every request by PortalAccessInterface. Only a member
 * reads what is for members: the rest see the same blocks, and only what the page tells them about
 * getting in is different.
 */
enum PortalReader: string
{
    case Member = 'member';

    /** Signed in and not a member, or nobody could tell */
    case Account = 'account';

    /** Signed in with an email still to verify, member or not */
    case Unverified = 'unverified';

    /** Nobody signed in */
    case Visitor = 'visitor';

    public function isMember(): bool
    {
        return $this === self::Member;
    }

    public function isVisitor(): bool
    {
        return $this === self::Visitor;
    }
}
