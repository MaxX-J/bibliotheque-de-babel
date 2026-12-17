<?php

namespace App\Models;

use Database\Factories\MarquePageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un marque-page, toujours privé (M2, M3, M13, règle 7).
 *
 * @property bool $a_convertir
 */
#[Fillable(['utilisateur_id', 'adresse_id', 'titre', 'a_convertir'])]
// Un marque-page : toujours privé, un seul par membre et par page
// (clé unique (utilisateur_id, adresse_id) dans la migration).
class MarquePage extends Model
{
    use Concerns\SeTrouveParIdentifiant;

    /** @use HasFactory<MarquePageFactory> */
    use HasFactory;

    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = null;

    protected $table = 'marque_pages';

    /** @var array<string, mixed> */
    protected $attributes = ['a_convertir' => false];

    protected function casts(): array
    {
        return ['a_convertir' => 'boolean'];
    }

    /** @return BelongsTo<Utilisateur, $this> */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class);
    }

    /** @return BelongsTo<Adresse, $this> */
    public function adresse(): BelongsTo
    {
        return $this->belongsTo(Adresse::class);
    }
}
