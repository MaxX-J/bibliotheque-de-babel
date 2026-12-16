<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Les compteurs d'un jour : pages lues, recherches (A11, règle 21).
 */
#[Fillable(['jour', 'pages_lues', 'recherches'])]
class ActiviteJour extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    // Une ligne par jour : la clé primaire est la date elle-même.
    protected $primaryKey = 'jour';

    protected $table = 'activites_jour';

    /**
     * Ajoute 1 au compteur du jour : 'pages_lues' ou 'recherches'. Aucune donnée personnelle.
     */
    /**
     * @param  'pages_lues'|'recherches'  $compteur
     */
    public static function compter(string $compteur): void
    {
        // La ligne à créer si c'est le premier événement du jour (le compteur visé à 1).
        $ligne = ['jour' => now()->toDateString(), 'pages_lues' => 0, 'recherches' => 0];
        $ligne[$compteur] = 1;

        // DB::raw : du SQL brut, ici « compteur + 1 » calculé par la base elle-même.
        $increment = match ($compteur) {
            'pages_lues' => DB::raw('pages_lues + 1'),
            'recherches' => DB::raw('recherches + 1'),
        };

        // upsert : INSERT de la ligne du jour, ou, si elle existe déjà, UPDATE compteur = compteur + 1.
        // Une seule requête atomique : deux lectures simultanées ne perdent pas de visite.
        self::query()->upsert([$ligne], ['jour'], [$compteur => $increment]);
    }

    protected function casts(): array
    {
        return ['jour' => 'date', 'pages_lues' => 'integer', 'recherches' => 'integer'];
    }
}
