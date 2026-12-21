<?php

declare(strict_types=1);

namespace Modules\Transparency\Domain;

use App\Domain\PrivateFiles\PrivateFileKind;
use App\Domain\PrivateFiles\PrivateFileRules;

/**
 * Limits of the document archive. Files go to the core's private store (core#1015): PDF and
 * spreadsheets without macros, read from their bytes, at most 10 MB, under the module's folder,
 * which TransparencyDocumentMediaSource claims.
 */
final class DocumentRules
{
    /** Characters (code points) at most */
    public const int TITLE_MAX_LENGTH = 200;

    /** Characters (code points) at most of the optional short description */
    public const int DESCRIPTION_MAX_LENGTH = 300;

    /** Where the private store keeps the files, with a random id below it */
    public const string FOLDER = 'transparency/documents/';

    public const int MAX_BYTES = PrivateFileRules::MAX_BYTES;

    public const int FISCAL_YEAR_MIN = 1900;

    /**
     * The latest fiscal year a document may belong to: next year's budget is written in the current one.
     */
    public static function latestFiscalYear(int $currentYear): int
    {
        return $currentYear + 1;
    }

    /**
     * @return list<PrivateFileKind>
     */
    public static function acceptedKinds(): array
    {
        return [PrivateFileKind::Pdf, PrivateFileKind::Xlsx, PrivateFileKind::Ods, PrivateFileKind::Csv];
    }
}
