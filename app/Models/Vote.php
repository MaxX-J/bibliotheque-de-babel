<?php

namespace App\Models;

use Database\Factories\VoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un vote par membre et par page, +1 ou −1 (M7, règle 10).
 */
#[Fillable(['utilisateur_id', 'adresse_id', 'valeur'])]
class Vote extends Model
{
    /** @use HasFactory<VoteFactory> */
    use HasFactory;

    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = null;

    public $incrementing = false;

    // Pas d'id : la clé primaire est le couple (utilisateur_id, adresse_id), un vote par
    // membre et par page. C'est elle qu'utilise l'upsert de VoteController.
    protected $primaryKey = null;

    protected function casts(): array
    {
        return ['valeur' => 'integer'];
    }

    /** @return BelongsTo<Adresse, $this> */
    public function adresse(): BelongsTo
    {
        return $this->belongsTo(Adresse::class);
    }
}
