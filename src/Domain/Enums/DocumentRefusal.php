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

    /** Only an assembly already held approves minutes */
    case ApprovingAssemblyNotHeld = 'approving_assembly_not_held';

    /** The approval day comes before the day of the assembly that approved them (display zone) */
    case ApprovalBeforeAssembly = 'approval_before_assembly';

    /** The approving assembly was held before the assembly the minutes record */
    case ApprovingAssemblyBeforeRecorded = 'approving_assembly_before_recorded';

    /** The approval day comes before the date of the minutes */
    case ApprovalBeforeDocument = 'approval_before_document';

    /** The file was replaced after the approval was asked for: what was approved is not what is there */
    case FileReplacedMeanwhile = 'file_replaced_meanwhile';

    /** Approved minutes keep the file the assembly approved */
    case ApprovedFileLocked = 'approved_file_locked';

    /** Approved minutes stay minutes */
    case ApprovedTypeLocked = 'approved_type_locked';

    /** Its type was deleted meanwhile */
    case TypeGone = 'type_gone';

    /** A type no longer used takes no more documents */
    case TypeNotInUse = 'type_not_in_use';

    /** The type started or stopped going by fiscal year since the document was written */
    case TypeChangedMeanwhile = 'type_changed_meanwhile';

    /** What the panel says, translated */
    public function message(): string
    {
        return (string) __('transparency::messages.documents.refusals.'.$this->value);
    }
}
