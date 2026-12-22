<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use App\Domain\PrivateFiles\Exceptions\PrivateFileUnavailableException;
use Modules\Transparency\Application\DTOs\DocumentDataDTO;
use Modules\Transparency\Domain\Exceptions\DocumentNotFoundException;
use Modules\Transparency\Domain\Exceptions\DocumentRefusedException;

/**
 * Every write of the document archive. The file goes to the core's private store under the module's
 * folder (PDF, `.xlsx`, `.ods` or `.csv`, read from the bytes, at most 10 MB); only its path, kind and
 * size are kept. A replaced or deleted file is let go of through the store, in the transaction that
 * changes the record, without keeping any earlier version.
 */
interface DocumentServiceInterface
{
    /**
     * @param  string  $localFile  the uploaded file's local path; its name is never kept
     * @param  bool  $silently  published without telling the members; it counts as told
     * @return string the new document's id
     *
     * @throws DocumentRefusedException|PrivateFileRefusedException|PrivateFileUnavailableException
     */
    public function create(DocumentDataDTO $data, string $localFile, bool $silently = false): string;

    /**
     * @param  string|null  $localFile  a new file that replaces the current one; null keeps it
     * @param  bool  $silently  published without telling the members; it counts as told
     *
     * Approved minutes keep their file and stay minutes: a new file or another kind is refused
     * before anything is stored.
     *
     * @throws DocumentNotFoundException|DocumentRefusedException|PrivateFileRefusedException|PrivateFileUnavailableException
     */
    public function update(string $id, DocumentDataDTO $data, ?string $localFile = null, bool $silently = false): void;

    /**
     * Deletes the document and lets go of its file. Nothing is deleted when the store refuses.
     *
     * @throws DocumentNotFoundException|PrivateFileRefusedException
     */
    public function delete(string $id): void;

    /**
     * Marks pending minutes as approved on a calendar day (`Y-m-d`): not after today in the display
     * zone and not before the minutes' date. An approving assembly, when given, is held already, on
     * a day not after the approval and not before the assembly the minutes record. With the file
     * path seen when approving, minutes whose file was replaced meanwhile are refused. From then on
     * their file is locked.
     *
     * @throws DocumentNotFoundException|DocumentRefusedException
     */
    public function approve(string $id, string $approvedOn, ?string $approvingAssemblyId, ?string $seenFilePath = null): void;

    /**
     * Takes approved minutes back to pending: the day and the approving assembly go.
     *
     * @throws DocumentNotFoundException|DocumentRefusedException
     */
    public function withdrawApproval(string $id): void;
}
