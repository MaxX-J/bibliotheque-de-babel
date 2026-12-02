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
#[Fillable(['utilisateur_id', 'adresse_id', 'contenu', 'est_publique', 'masque_le', 'a_convertir'])]
class Annotation extends Model
{
    use Concerns\SeTrouveParIdentifiant;

    /** @use HasFactory<AnnotationFactory> */
    use HasFactory;

    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = 'maj_le';

    protected $table = 'annotations';

    /** @var array<string, mixed> */
    protected $attributes = ['a_convertir' => false];

    protected function casts(): array
    {
        return ['est_publique' => 'boolean', 'masque_le' => 'datetime', 'a_convertir' => 'boolean'];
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
