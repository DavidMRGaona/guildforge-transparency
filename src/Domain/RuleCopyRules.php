<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain;

use App\Domain\PrivateFiles\PrivateFileKind;

/**
 * The PDF of the certified or registered copy («copia diligenciada o inscrita») a version of the
 * rules may carry: kept by the core's private store like the archive's documents, only PDF and with
 * the same size limit, under a folder of its own that RuleVersionCopyMediaSource claims.
 */
final class RuleCopyRules
{
    /** Where the private store keeps the copies, with a random id below it */
    public const string FOLDER = 'transparency/rules/';

    public const int MAX_BYTES = DocumentRules::MAX_BYTES;

    /**
     * @return list<PrivateFileKind>
     */
    public static function acceptedKinds(): array
    {
        return [PrivateFileKind::Pdf];
    }
}
