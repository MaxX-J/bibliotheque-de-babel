<?php

namespace App\Http\Requetes;

use App\Models\Utilisateur;
use Illuminate\Http\Request;

/**
 * Sur une route ouverte aux visiteurs, le membre connecté s'il a envoyé un jeton valide et
 * que son compte n'est pas suspendu ; sinon null, et la requête est traitée comme celle
 * d'un visiteur.
 */
final class Lecteur
{
    public static function depuis(Request $request): ?Utilisateur
    {
        $utilisateur = $request->user('sanctum');

        return $utilisateur instanceof Utilisateur && ! $utilisateur->estSuspendu() ? $utilisateur : null;
    }
}
