<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Un réglage clé/valeur : inscriptions, quota (A8, A10, règle 22).
 */
#[Fillable(['cle', 'valeur'])]
// Les réglages modifiables dans le back-office, rangés en clé -> valeur
// (par exemple inscriptions_ouvertes -> 1). Lus par App\Bibliotheque\Reglages.
class Reglage extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'cle';

    // La clé primaire est un texte (le nom du réglage), pas un entier auto-incrémenté.
    protected $keyType = 'string';

    protected $table = 'reglages';
}
