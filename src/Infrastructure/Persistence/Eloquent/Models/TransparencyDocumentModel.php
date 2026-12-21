<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Models;

use App\Domain\PrivateFiles\PrivateFileKind;
use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Transparency\Domain\Enums\DocumentStatus;
use Modules\Transparency\Domain\Enums\DocumentType;

/**
 * A document of the archive. Written only through DocumentServiceInterface, which keeps the file in
 * the core's private store and lets go of it when the record no longer names it.
 *
 * @property string $id
 * @property string $title
 * @property DocumentType $type
 * @property Carbon $document_date
 * @property int|null $fiscal_year
 * @property string|null $description
 * @property DocumentStatus $status
 * @property string $file_path
 * @property PrivateFileKind $file_kind
 * @property int $file_bytes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class TransparencyDocumentModel extends Model
{
    use HasUuids;
    use StoresInstantsInStorageTimezone;

    protected $table = 'transparency_documents';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'type',
        'document_date',
        'fiscal_year',
        'description',
        'status',
        'file_path',
        'file_kind',
        'file_bytes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
            'document_date' => 'date:Y-m-d',
            'fiscal_year' => 'integer',
            'status' => DocumentStatus::class,
            'file_kind' => PrivateFileKind::class,
            'file_bytes' => 'integer',
        ];
    }
}
