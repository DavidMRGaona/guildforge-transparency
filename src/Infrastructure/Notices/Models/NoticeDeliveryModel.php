<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A notice on its way out: the last account it got to. Its row goes with its last batch, so a job
 * that runs again finds nothing to send.
 *
 * @property string $id
 * @property string|null $delivered_through
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class NoticeDeliveryModel extends Model
{
    use StoresInstantsInStorageTimezone;

    protected $table = 'transparency_notice_deliveries';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['id', 'delivered_through'];
}
