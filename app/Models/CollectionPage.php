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
// La table de liaison collection <-> adresse, avec une position (l'ordre des pages).
// Une même adresse peut revenir plusieurs fois, à des positions différentes.
class CollectionPage extends Model
{
    // Pas de colonnes cree_le / maj_le dans cette table.
    public $timestamps = false;

    // Pas d'id auto-incrémenté : la clé est le couple (collection_id, position),
    // que CollectionController réécrit en entier à chaque changement.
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
