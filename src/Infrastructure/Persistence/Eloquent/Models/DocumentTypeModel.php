<?php

declare(strict_types=1);

namespace Modules\Transparency\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Transparency\Domain\Enums\DocumentType;

/**
 * What is stored of a type of document: all of an own one and, of the platform's, what was changed.
 * Read through DocumentTypesInterface, which knows the rest, and written through
 * DocumentTypeServiceInterface.
 *
 * @property string $key
 * @property string|null $name null for one of the platform's as it came
 * @property string|null $group_name null for one of the platform's as it came
 * @property string|null $description what an own one is for; null for the platform's
 * @property bool|null $by_fiscal_year null for the platform's
 * @property int|null $position null while it keeps the place it came with
 * @property bool $in_use
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class DocumentTypeModel extends Model
{
    use StoresInstantsInStorageTimezone;

    /** How many documents it has, for the panel's list alone, which counts them once; not a column */
    public int $documents = 0;

    protected $table = 'transparency_document_types';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = ['key', 'name', 'group_name', 'description', 'by_fiscal_year', 'position', 'in_use'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['in_use' => true];

    /**
     * Holds the list until the transaction ends: names, places and how many there are depend on
     * every type, so one change waits for another. The row of «Otro documento» stands for all of
     * them, since it is the one that can never go; with nothing in it, it changes nothing.
     */
    public static function lockList(): void
    {
        self::query()->insertOrIgnore(['key' => DocumentType::Other->value, 'created_at' => now(), 'updated_at' => now()]);
        self::query()->whereKey(DocumentType::Other->value)->lockForUpdate()->first();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['by_fiscal_year' => 'boolean', 'position' => 'integer', 'in_use' => 'boolean'];
    }
}
