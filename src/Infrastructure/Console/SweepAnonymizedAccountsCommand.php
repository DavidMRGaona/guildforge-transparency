<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Console;

use App\Domain\Privacy\Exceptions\RetentionPolicyUnavailableException;
use Illuminate\Console\Command;
use Modules\Transparency\Infrastructure\Services\AnonymizedAccountsSweep;

/**
 * Daily sweep (and by hand): accounts anonymized while the module was off (enabling a module runs
 * no hook of its own, so it catches up here) and names of the board whose period is over.
 */
final class SweepAnonymizedAccountsCommand extends Command
{
    protected $signature = 'transparency:sweep-anonymized';

    protected $description = 'Erase what the module still keeps of anonymized accounts, and the names of the board whose retention period is over';

    public function handle(AnonymizedAccountsSweep $sweep): int
    {
        try {
            $complete = $sweep->run();
        } catch (RetentionPolicyUnavailableException) {
            // The core warns once a day; the next run tries again
            $this->components->warn('Nothing erased: the retention period cannot be read.');

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            // report() leaves the message in the log; the console shows only the class
            report($exception);
            $this->components->error('The sweep failed: '.$exception::class);

            return self::FAILURE;
        }

        if (! $complete) {
            $this->components->error('Some accounts could not be erased: see the log.');

            return self::FAILURE;
        }

        $this->components->info('Anonymized accounts swept.');

        return self::SUCCESS;
    }
}
