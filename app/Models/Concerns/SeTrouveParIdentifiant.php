<?php

namespace App\Models\Concerns;

use App\Exceptions\ErreurApi;

/**
 * Retrouve un enregistrement par l'identifiant reçu dans l'URL, ou répond 404 au format du
 * contrat. L'identifiant est une chaîne de chiffres : « abc » ou « 1.5 » n'existent pas.
 */
trait SeTrouveParIdentifiant
{
    public static function trouverOuEchouer(mixed $id, string $message): static
    {
        $modele = is_string($id) && ctype_digit($id) ? static::query()->find($id) : null;

        return $modele instanceof static ? $modele : throw ErreurApi::introuvable('id', $message);
    }
}
