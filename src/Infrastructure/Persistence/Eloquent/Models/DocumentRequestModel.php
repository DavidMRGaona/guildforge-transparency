<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Transparency\Domain\Enums\RequestStatus;

/**
 * A member's request to the board for a document that is not published (LO 1/2002, art. 14.2).
 *
 * @property string $id
 * @property string $user_id
 * @property string $document
 * @property string $purpose
 * @property RequestStatus $status
 * @property string|null $response
 * @property string|null $closed_by
 * @property Carbon|null $closed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read UserModel|null $requester
 */
final class DocumentRequestModel extends Model
{
    use HasUuids;
    use StoresInstantsInStorageTimezone;

    protected $table = 'transparency_document_requests';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['user_id', 'document', 'purpose', 'status', 'response', 'closed_by', 'closed_at'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class,
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<UserModel, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'user_id')->withTrashed();
    }

    /**
     * @return BelongsTo<UserModel, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'closed_by')->withTrashed();
    }
}
