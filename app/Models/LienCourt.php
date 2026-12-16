<?php

namespace App\Models;

use Database\Factories\LienCourtFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un lien court vers une page, un livre ou une collection : exactement une cible (V11, V12, règle 11).
 *
 * @property Carbon $cree_le
 * @property Carbon|null $expire_le
 * @property Carbon|null $masque_le
 */
#[Fillable(['slug', 'utilisateur_id', 'collection_id', 'adresse_id', 'passage', 'visites', 'expire_le', 'masque_le'])]
// Un lien court vise UNE chose : collection_id ou adresse_id est rempli, l'autre est null.
// utilisateur_id est null pour un lien créé par un visiteur.
class LienCourt extends Model
{
    /** @use HasFactory<LienCourtFactory> */
    use HasFactory;

    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = null;

    protected $table = 'liens_courts';

    protected function casts(): array
    {
        // expire_le en datetime : on peut écrire $lien->expire_le->isPast().
        return ['visites' => 'integer', 'expire_le' => 'datetime', 'masque_le' => 'datetime'];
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

    /** @return BelongsTo<Collection, $this> */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }
}
