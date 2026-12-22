<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Transparency\Domain\Enums\MemberNoticeKind;

/**
 * A notice on its way out: what it tells, so any job can carry it on, and the last account it got
 * to. Its row goes with its last batch, so a job that runs again finds nothing to send.
 *
 * @property string $id
 * @property MemberNoticeKind $kind
 * @property array<string, mixed> $content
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
    protected $fillable = ['id', 'kind', 'content', 'delivered_through'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => MemberNoticeKind::class, 'content' => 'array'];
    }
}
