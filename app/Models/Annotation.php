<?php

namespace App\Models;

use Database\Factories\AnnotationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une annotation d'un membre sur une page, publique ou privée, 2 000 caractères au plus (M6, V14, règle 9).
 *
 * @property bool $a_convertir
 */
// Les colonnes remplissables par create()/update() (protection contre l'affectation de masse).
#[Fillable(['utilisateur_id', 'adresse_id', 'contenu', 'est_publique', 'masque_le', 'a_convertir'])]
class Annotation extends Model
{
    // Ajoute Annotation::trouverOuEchouer($id, $message) : le modèle ou une 404 du contrat.
    use Concerns\SeTrouveParIdentifiant;

    /** @use HasFactory<AnnotationFactory> */
    use HasFactory;

    public const CREATED_AT = 'cree_le';

    // Eloquent remplit cree_le et maj_le tout seul à chaque create() et update().
    public const UPDATED_AT = 'maj_le';

    protected $table = 'annotations';

    /** @var array<string, mixed> */
    // Valeur par défaut côté PHP, avant même l'enregistrement.
    protected $attributes = ['a_convertir' => false];

    protected function casts(): array
    {
        // SQLite range les booléens en 0/1 : le cast les rend en vrais true/false.
        return ['est_publique' => 'boolean', 'masque_le' => 'datetime', 'a_convertir' => 'boolean'];
    }

    /** @return BelongsTo<Utilisateur, $this> */
    // Relation n-1 (inverse de hasMany) : l'annotation appartient à un membre
    // (colonne utilisateur_id). $annotation->utilisateur donne le modèle Utilisateur.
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
