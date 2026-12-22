<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use App\Domain\PrivateFiles\Exceptions\PrivateFileRefusedException;
use App\Domain\PrivateFiles\Exceptions\PrivateFileUnavailableException;
use DateTimeImmutable;
use Modules\Transparency\Application\DTOs\RuleVersionChangesDTO;
use Modules\Transparency\Domain\Enums\RuleKind;
use Modules\Transparency\Domain\Exceptions\RuleTextNotRecognisedException;
use Modules\Transparency\Domain\Exceptions\RuleVersionNotFoundException;
use Modules\Transparency\Domain\Exceptions\RuleVersionRefusedException;
use Modules\Transparency\Domain\Rules\ParsedRuleText;

/**
 * Every write to the versions of the statutes and the internal rules. Dates are calendar days.
 * The text is parsed again on every save and its articles replaced: a text without articles is
 * never kept. At most one version of each kind is in force and one is proposed, also when two
 * people act at once.
 */
interface RuleVersionServiceInterface
{
    /**
     * What a text would be kept as, without keeping it.
     *
     * @throws RuleTextNotRecognisedException
     */
    public function preview(string $text, RuleKind $kind): ParsedRuleText;

    /**
     * A new draft; returns its id.
     *
     * @throws RuleTextNotRecognisedException
     */
    public function create(RuleKind $kind, string $name, string $text): string;

    /**
     * @throws RuleVersionNotFoundException
     * @throws RuleVersionRefusedException
     * @throws RuleTextNotRecognisedException
     */
    public function update(string $id, RuleVersionChangesDTO $changes): void;

    /**
     * A draft becomes the proposal for the assembly of that day; members read it.
     *
     * @param  bool  $silently  without telling the members; it counts as told
     *
     * @throws RuleVersionNotFoundException
     * @throws RuleVersionRefusedException
     */
    public function propose(string $id, DateTimeImmutable $assemblyOn, bool $silently = false): void;

    /**
     * A proposal goes back to draft.
     *
     * @throws RuleVersionNotFoundException
     * @throws RuleVersionRefusedException
     */
    public function withdraw(string $id): void;

    /**
     * A draft or a proposal comes into force; the version in force until now, if any, is repealed
     * on the same day, in the same transaction.
     *
     * @param  bool  $silently  without telling the members; it counts as told
     * @return string|null the id of the version it repealed
     *
     * @throws RuleVersionNotFoundException
     * @throws RuleVersionRefusedException
     */
    public function bringIntoForce(string $id, DateTimeImmutable $approvedOn, ?DateTimeImmutable $registeredOn = null, bool $silently = false): ?string;

    /**
     * The version in force is repealed without another one taking its place.
     *
     * @throws RuleVersionNotFoundException
     * @throws RuleVersionRefusedException
     */
    public function repeal(string $id, DateTimeImmutable $repealedOn): void;

    /**
     * A draft is kept as an old version, already repealed: for loading the association's history.
     *
     * @throws RuleVersionNotFoundException
     * @throws RuleVersionRefusedException
     */
    public function recordAsRepealed(string $id, DateTimeImmutable $approvedOn, DateTimeImmutable $repealedOn, ?DateTimeImmutable $registeredOn = null): void;

    /**
     * Keeps the PDF of the version's certified or registered copy in the core's private store (only
     * PDF, at most 10 MB, read from its bytes), replacing the one it had, which is let go of.
     *
     * @param  string  $localFile  the uploaded file's local path; its name is never kept
     *
     * @throws RuleVersionNotFoundException
     * @throws PrivateFileRefusedException
     * @throws PrivateFileUnavailableException
     */
    public function attachCopy(string $id, string $localFile): void;

    /**
     * Lets go of the version's copy, if it has one. Nothing changes when the store refuses.
     *
     * @throws RuleVersionNotFoundException
     * @throws PrivateFileRefusedException
     */
    public function removeCopy(string $id): void;

    /**
     * Only drafts and proposals; their copy is let go of with them.
     *
     * @throws RuleVersionNotFoundException
     * @throws RuleVersionRefusedException
     */
    public function delete(string $id): void;
}
