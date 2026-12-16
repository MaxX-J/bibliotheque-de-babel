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
        // user('sanctum') : on demande à Sanctum de lire le jeton s'il y en a un, SANS exiger
        // qu'il soit là (la route n'a pas le middleware auth:sanctum). Jeton absent ou faux : null.
        $utilisateur = $request->user('sanctum');

        // Un compte suspendu est traité comme un visiteur sur les routes ouvertes.
        return $utilisateur instanceof Utilisateur && ! $utilisateur->estSuspendu() ? $utilisateur : null;
    }
}
