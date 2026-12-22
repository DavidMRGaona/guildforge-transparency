<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Transparency\Infrastructure\Notices\NoticeRecovery;

/**
 * Every few minutes: sends the notices to the members whose job was lost, and drops the oldest.
 */
final class ResumeNoticesCommand extends Command
{
    protected $signature = 'transparency:resume-notices';

    protected $description = 'Send the notices to the members left behind by a lost job, and drop those too old';

    public function handle(NoticeRecovery $recovery): int
    {
        if ($recovery->run()) {
            return self::SUCCESS;
        }

        $this->components->error('Some notices could not be taken up again; the next run tries them. See the log.');

        return self::FAILURE;
    }
}
