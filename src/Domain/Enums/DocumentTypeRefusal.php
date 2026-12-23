<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain\Enums;

use Modules\Transparency\Domain\DocumentTypeRules;

/**
 * Why a change to the types of document is refused.
 */
enum DocumentTypeRefusal: string
{
    case NameTaken = 'name_taken';

    case GroupNameTaken = 'group_name_taken';

    case TooMany = 'too_many';

    /** Deleted since */
    case Gone = 'gone';

    /** One of the platform's: neither deleted nor sorted another way */
    case OfThePlatform = 'of_the_platform';

    /** Only a type without documents, drafts included, is deleted */
    case HasDocuments = 'has_documents';

    /** Only a type without documents changes how they are sorted */
    case SortingLocked = 'sorting_locked';

    /** «Otro documento» is always offered */
    case AlwaysInUse = 'always_in_use';

    /** The types were others when they were put in order */
    case ListChanged = 'list_changed';

    /** What the panel says, translated */
    public function message(int $documents = 0): string
    {
        return trans_choice('transparency::messages.document_types.refusals.'.$this->value, $documents, [
            'count' => $documents,
            'max' => DocumentTypeRules::MAX_TYPES,
        ]);
    }
}
