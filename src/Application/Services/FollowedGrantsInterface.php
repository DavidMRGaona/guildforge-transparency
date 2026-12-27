<?php

declare(strict_types=1);

namespace Modules\Transparency\Application\Services;

use Modules\Transparency\Application\DTOs\GrantOffersDTO;
use Modules\Transparency\Application\DTOs\GrantRefreshDTO;
use Modules\Transparency\Application\DTOs\GrantTextsDTO;
use Modules\Transparency\Application\DTOs\ReceivedByHandDTO;
use Modules\Transparency\Application\DTOs\ReceivedSeenDTO;
use Modules\Transparency\Domain\Exceptions\GrantFollowRefusedException;

/**
 * The grants of the portal that follow one of the treasury, which the core reads from whatever
 * module keeps them (core#1026). Somebody chooses each one and says its words; only its amounts
 * follow the books. The portal shows what is kept here and never asks the treasury, so one that does
 * not answer, or is not there any more, takes nothing away.
 */
interface FollowedGrantsInterface
{
    /**
     * Those of the treasury that no grant of the portal follows. Asked once per request.
     */
    public function offers(): GrantOffersDTO;

    /**
     * The ones written by hand that may be the same: with the amount awarded, or of the same grantor
     * and year.
     *
     * @return list<string> what each one is for, with its year
     */
    public function similarTo(string $grantId): array;

    /**
     * Shows one of the treasury in the portal, with those words and its amounts
     *
     * @param  ReceivedByHandDTO|null  $received  given, what was received is that and never follows the treasury
     *
     * @throws GrantFollowRefusedException
     */
    public function add(string $grantId, GrantTextsDTO $texts, ?ReceivedByHandDTO $received = null): void;

    /**
     * Makes one written by hand follow one of the treasury: it keeps its words, its year and its
     * resolution, and takes the amounts
     *
     * @param  ReceivedSeenDTO  $seen  refused when something else is written now, or when what is written would be lost to a treasury that says less than was seen
     * @param  ReceivedByHandDTO|null  $received  given, what was received is that and never follows the treasury
     *
     * @throws GrantFollowRefusedException
     */
    public function link(string $recordId, string $grantId, ReceivedSeenDTO $seen, ?ReceivedByHandDTO $received = null): void;

    /**
     * Back to being written by hand, as it is, whatever the treasury answers. One out of the portal
     * because the treasury had withdrawn it is shown again.
     *
     * @param  bool  $withdrawnSeen  whether somebody was told so: refused when it was withdrawn meanwhile
     *
     * @throws GrantFollowRefusedException
     */
    public function unlink(string $recordId, bool $withdrawnSeen): void;

    /** Whether any grant of the portal follows the treasury */
    public function anyFollowed(): bool;

    /**
     * Reads the amounts again. Only an answer of the module that gave a grant changes it, or takes it
     * out of the portal when it is not awarded any more.
     */
    public function refresh(): GrantRefreshDTO;
}
