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
        // No failure in either case: the portal goes on with the last ones. The core warns once a day of
        // a treasury that cannot be read, and a failed task would be an error of the site every hour.
        if ($grants->refresh()->outcome === ReceivedGrantsOutcome::Unavailable) {
            $this->components->warn('The grants of the treasury could not be read. The portal goes on with the last amounts. See the log.');
        }

        return self::SUCCESS;
    }
}
