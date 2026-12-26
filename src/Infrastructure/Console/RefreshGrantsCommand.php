<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Console;

use App\Application\Association\Grants\Enums\ReceivedGrantsOutcome;
use Illuminate\Console\Command;
use Modules\Transparency\Application\Services\FollowedGrantsInterface;

/**
 * Every hour: brings the amounts of the grants that follow the treasury up to date.
 */
final class RefreshGrantsCommand extends Command
{
    protected $signature = 'transparency:refresh-grants';

    protected $description = 'Bring the amounts of the grants that follow the treasury up to date';

    public function handle(FollowedGrantsInterface $grants): int
    {
        // Nobody keeping them any more is no failure: the portal goes on with the last ones
        if ($grants->refresh()->outcome !== ReceivedGrantsOutcome::Unavailable) {
            return self::SUCCESS;
        }

        $this->components->error('The grants of the treasury could not be read. The portal goes on with the last amounts. See the log.');

        return self::FAILURE;
    }
}
