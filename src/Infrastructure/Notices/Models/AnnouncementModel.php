<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Notices\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Transparency\Domain\Enums\AnnouncedThing;
use Modules\Transparency\Domain\Notices\Publication;

/**
 * A document or version of the rules members were told of, or are about to be.
 *
 * @property string $id
 * @property AnnouncedThing $subject_type
 * @property string $subject_id
 * @property string|null $notice_id the notice it went in; null while it waits, or when nobody was told
 * @property Carbon|null $announced_at null while it waits
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class AnnouncementModel extends Model
{
    use HasUuids;
    use StoresInstantsInStorageTimezone;

    protected $table = 'transparency_announcements';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['subject_type', 'subject_id', 'notice_id', 'announced_at'];

    public function publication(): Publication
    {
        return new Publication($this->subject_type, $this->subject_id);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subject_type' => AnnouncedThing::class,
            'announced_at' => 'datetime',
        ];
    }
}
