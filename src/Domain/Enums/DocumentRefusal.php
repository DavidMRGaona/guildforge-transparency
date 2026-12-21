<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

/**
 * Why a change to a document of the archive is refused.
 */
enum DocumentRefusal: string
{
    /** Only minutes are approved */
    case NotMinutes = 'not_minutes';

    case AlreadyApproved = 'already_approved';

    case NotApproved = 'not_approved';

    /** Not a calendar day, or a day still to come in the display zone */
    case InvalidApprovalDate = 'invalid_approval_date';

    /** No such assembly, or a cancelled one */
    case AssemblyNotFound = 'assembly_not_found';

    /** Approved minutes keep the file the assembly approved */
    case ApprovedFileLocked = 'approved_file_locked';

    /** Approved minutes stay minutes */
    case ApprovedTypeLocked = 'approved_type_locked';

    /** What the panel says, translated */
    public function message(): string
    {
        return (string) __('transparency::messages.documents.refusals.'.$this->value);
    }
}
