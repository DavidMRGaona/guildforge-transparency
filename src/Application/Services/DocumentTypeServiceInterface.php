<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Application\DTOs\DocumentTypeDataDTO;
use Modules\Transparency\Domain\Exceptions\DocumentTypeRefusedException;

/**
 * Every write of the types of document. None of them tells the members anything nor counts as a
 * change to the documents.
 */
interface DocumentTypeServiceInterface
{
    /**
     * A type of the association's own, before «Otro documento» while that is the last one.
     *
     * @return string its key
     *
     * @throws DocumentTypeRefusedException
     */
    public function create(DocumentTypeDataDTO $data): string;

    /**
     * Renames a type and, of an own one, says what it is for: the platform's keep their own sentence,
     * and a description given for one is ignored. How its documents are sorted changes only for an own type without any. One of
     * the platform's with a name as it came keeps following the translation.
     *
     * @throws DocumentTypeRefusedException
     */
    public function update(string $key, DocumentTypeDataDTO $data): void;

    /**
     * Takes one of the platform's back to the names it came with.
     *
     * @throws DocumentTypeRefusedException
     */
    public function restoreNames(string $key): void;

    /**
     * From now on it is not offered for new documents; those it has keep it.
     *
     * @throws DocumentTypeRefusedException
     */
    public function stopUsing(string $key): void;

    /**
     * @throws DocumentTypeRefusedException
     */
    public function useAgain(string $key): void;

    /**
     * @param  list<string>  $keys  every type there is, once, in the new order
     *
     * @throws DocumentTypeRefusedException
     */
    public function reorder(array $keys): void;

    /**
     * An own type without documents, drafts included.
     *
     * @throws DocumentTypeRefusedException
     */
    public function delete(string $key): void;

    /**
     * How many documents each type has, drafts included; those of an unknown type count as other.
     *
     * @return array<string, int> by key, every type there is
     */
    public function documentCounts(): array;
}
