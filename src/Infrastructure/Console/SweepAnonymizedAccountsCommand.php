<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Transparency\Infrastructure\Services\AnonymizedAccountsSweep;

/**
 * Daily sweep (and by hand): an account anonymized while the module was off reached no listener,
 * and enabling a module runs no hook of its own, so the module catches up here.
 */
final class SweepAnonymizedAccountsCommand extends Command
{
    protected $signature = 'transparency:sweep-anonymized';

    protected $description = 'Remove the traces of anonymized accounts that the module missed (board links, requests for documentation)';

    public function handle(AnonymizedAccountsSweep $sweep): int
    {
        try {
            $sweep->forAllAnonymized();
        } catch (\Throwable $exception) {
            // report() leaves the message in the log; the console shows only the class
            report($exception);
            $this->components->error('The sweep failed: '.$exception::class);

            return self::FAILURE;
        }

        $this->components->info('Anonymized accounts swept.');

        return self::SUCCESS;
    }
}
