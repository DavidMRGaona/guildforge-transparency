<?php

declare(strict_types=1);

namespace Modules\Transparency\Tests\Support;

use App\Application\Services\SettingsServiceInterface;
use App\Infrastructure\Time\StorageTimezoneResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Keeps the dates of a test in the storage zone given, as a site with that marker does
 */
trait StoresDatesInAZone
{
    protected function storeDatesIn(string $zone): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => StorageTimezoneResolver::SETTING_KEY],
            ['id' => (string) Str::uuid(), 'value' => $zone, 'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()],
        );
        (new StorageTimezoneResolver)->apply($this->app);
        app(SettingsServiceInterface::class)->clearCache();
    }
}
