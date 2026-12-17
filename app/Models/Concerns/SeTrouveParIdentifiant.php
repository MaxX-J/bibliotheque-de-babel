<?php

namespace App\Models\Concerns;

use App\Exceptions\ErreurApi;

/**
 * Retrouve un enregistrement par l'identifiant reçu dans l'URL, ou répond 404 au format du
 * contrat. L'identifiant est une chaîne de chiffres : « abc » ou « 1.5 » n'existent pas.
 */
// Un trait : du code partagé par plusieurs modèles (use SeTrouveParIdentifiant;).
trait SeTrouveParIdentifiant
{
    public static function trouverOuEchouer(mixed $id, string $message): static
    {
        // static : le modèle qui utilise le trait (Annotation, Collection…).
        // Un id qui n'est pas fait de chiffres ne déclenche même pas de requête SQL.
        $modele = is_string($id) && ctype_digit($id) ? static::query()->find($id) : null;

        return $modele instanceof static ? $modele : throw ErreurApi::introuvable('id', $message);
    }
}
