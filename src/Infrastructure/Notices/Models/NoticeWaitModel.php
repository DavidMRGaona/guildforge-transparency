<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The wait of a kind of notice: everything null while none is running. Whoever writes or sends locks
 * its row first.
 *
 * @property string $name
 * @property string|null $wait_id another one each time the wait starts again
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
    protected $fillable = ['name', 'wait_id', 'started_at', 'due_at'];

    /**
     * The row of a kind of notice, created the first time and locked until the transaction ends.
     */
    public static function locked(string $name): self
    {
        self::query()->insertOrIgnore(['name' => $name]);

        return self::query()->lockForUpdate()->findOrFail($name);
    }

    /** Its notice went out, or was given up */
    public function finish(): void
    {
        $this->update(['wait_id' => null, 'started_at' => null, 'due_at' => null]);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'due_at' => 'datetime'];
    }
}
