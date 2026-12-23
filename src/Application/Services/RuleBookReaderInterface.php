<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Application\DTOs\DownloadableDocumentDTO;
use Modules\Transparency\Application\DTOs\RuleBookDTO;
use Modules\Transparency\Application\DTOs\RuleBookSummaryDTO;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Exceptions\RuleVersionNotFoundException;

/**
 * What the portal shows of the statutes and the internal rules. Members read the published versions
 * (proposals, the one in force, repealed ones) and drafts are the panel's. What is public of a kind
 * is its version in force alone, without its certified copy. Who reads what is decided before
 * (PortalAccessInterface).
 */
interface RuleBookReaderInterface
{
    /**
     * Both kinds, statutes first.
     *
     * @return list<RuleBookSummaryDTO>
     */
    public function summaries(): array;

    /**
     * The kinds given as anybody reads them, statutes first. Without the day of their last change,
     * which also moves with the copy and the proposal.
     *
     * @return list<RuleBookSummaryDTO>
     */
    public function publicSummaries(RuleKind ...$kinds): array;

    /**
     * The page of a kind with the version asked for, or by default the one in force, else the
     * proposal; none when nothing is in force or proposed.
     *
     * @throws RuleVersionNotFoundException a version that is not a published one of this kind
     */
    public function book(RuleKind $kind, ?string $versionId = null): RuleBookDTO;

    /**
     * The page of a kind as anybody reads it: the version in force, without its id, or none without
     * telling of any other version.
     */
    public function publicBook(RuleKind $kind): RuleBookDTO;

    /**
     * The certified copy of a published version, ready to hand over; null for a draft, a version
     * without a copy, one that does not exist or a malformed id alike.
     */
    public function copy(string $versionId): ?DownloadableDocumentDTO;
}
