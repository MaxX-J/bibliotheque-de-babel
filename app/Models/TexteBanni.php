<?php

namespace App\Models;

use Database\Factories\TexteBanniFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un texte banni, stocké en clair et normalisé (A5, A6, A7, B5, règles 16 à 18).
 *
 * @property Carbon $cree_le
 * @property Carbon|null $decide_le
 */
#[Fillable(['texte', 'empreinte', 'motif', 'origine_id', 'statut', 'decide_le'])]
// Un texte banni : par nous (origine = notre bibliothèque) ou relevé chez un pair.
// statut : propose (relevé, en attente), applique, ou rejete. Seul « applique » masque
// ce que nos membres ont publié sur les pages qui le contiennent.
class TexteBanni extends Model
{
    /** @use HasFactory<TexteBanniFactory> */
    use HasFactory;

    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = null;

    protected $table = 'textes_bannis';

    protected function casts(): array
    {
        return ['decide_le' => 'datetime'];
    }

    /** @return BelongsTo<Bibliotheque, $this> */
    public function origine(): BelongsTo
    {
        // La colonne ne s'appelle pas bibliotheque_id : on donne son nom en 2e argument.
        return $this->belongsTo(Bibliotheque::class, 'origine_id');
    }
}
