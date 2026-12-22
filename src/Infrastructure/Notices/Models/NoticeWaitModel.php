<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The wait of a kind of notice: both instants null while none is running. Whoever writes or sends
 * locks its row first.
 *
 * @property string $name
 * @property Carbon|null $started_at
 * @property Carbon|null $due_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class NoticeWaitModel extends Model
{
    use StoresInstantsInStorageTimezone;

    public const string PUBLICATIONS = 'publications';

    protected $table = 'transparency_notice_waits';

    protected $primaryKey = 'name';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'started_at', 'due_at'];

    /**
     * The row of a kind of notice, created the first time and locked until the transaction ends.
     */
    public static function locked(string $name): self
    {
        self::query()->insertOrIgnore(['name' => $name]);

        return self::query()->lockForUpdate()->findOrFail($name);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'due_at' => 'datetime'];
    }
}
