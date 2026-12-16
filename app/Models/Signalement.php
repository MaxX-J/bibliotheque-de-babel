<?php

namespace App\Models;

use Database\Factories\SignalementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Un signalement vise exactement un contenu publié (V17, V18, A4, règle 13).
 */
#[Fillable(['annotation_id', 'collection_id', 'lien_court_id', 'auteur_id', 'motif', 'statut', 'traite_par_id', 'traite_le'])]
// Un signalement vise une annotation, une collection OU un lien court (une seule des
// trois colonnes est remplie). statut : en_attente, puis traité par un administrateur.
// auteur_id devient null si l'auteur supprime son compte (nullOnDelete).
class Signalement extends Model
{
    /** @use HasFactory<SignalementFactory> */
    use HasFactory;

    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = null;

    protected $table = 'signalements';

    protected function casts(): array
    {
        return ['traite_le' => 'datetime'];
    }
}
