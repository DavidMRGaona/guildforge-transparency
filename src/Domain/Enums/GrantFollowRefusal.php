<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * Why a grant of the portal cannot follow one of the treasury, or stop doing it.
 */
enum GrantFollowRefusal: string
{
    /** What the treasury has cannot be read now */
    case Unreadable = 'unreadable';

    /** It is not awarded, or was deleted there */
    case NotOffered = 'not_offered';

    /** Another grant of the portal already follows it */
    case AlreadyFollowed = 'already_followed';

    /** The one of the portal is not as whoever decided saw it: deleted, following another, withdrawn or written */
    case RecordChanged = 'record_changed';

    /** The treasury says now that less was received than when somebody chose it, and than is written here */
    case ReceivesLess = 'receives_less';

    /** What the panel says, translated */
    public function message(): string
    {
        return (string) __('transparency::messages.grants.treasury.refusals.'.$this->value);
    }
}
