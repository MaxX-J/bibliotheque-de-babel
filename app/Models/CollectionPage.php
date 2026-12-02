<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une page à une position d'une collection. Clé (collection_id, position) : une même page
 * peut revenir deux fois (règle 8).
 *
 * @property bool $a_convertir
 */
#[Fillable(['collection_id', 'position', 'adresse_id', 'a_convertir'])]
class CollectionPage extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    /** @var array<string, mixed> */
    protected $attributes = ['a_convertir' => false];

    protected function casts(): array
    {
        return ['position' => 'integer', 'a_convertir' => 'boolean'];
    }

    /** @return BelongsTo<Collection, $this> */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    /** @return BelongsTo<Adresse, $this> */
    public function adresse(): BelongsTo
    {
        return $this->belongsTo(Adresse::class);
    }
}
