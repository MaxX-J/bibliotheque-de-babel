<?php

use App\Models\Utilisateur;
use Illuminate\Support\Facades\Broadcast;

/*
 * Canal privé d'un utilisateur, pour les événements qui ne regardent que lui.
 * La recherche réseau, elle, publie sur le canal public recherche-reseau.{identifiant}
 * (contrat, V15) : il ne passe pas par ici.
 *
 * Pour s'abonner à un canal privé, le front (Laravel Echo) appelle /api/broadcasting/auth
 * avec son jeton Sanctum (bootstrap/app.php). Laravel charge alors le membre connecté et
 * appelle la fonction ci-dessous : true = abonnement accepté, false = refusé (403).
 */
Broadcast::channel('App.Models.Utilisateur.{id}', function (Utilisateur $utilisateur, string $id) {
    // {id} vient du nom du canal demandé : on n'écoute que SON propre canal.
    return (string) $utilisateur->id === $id;
});
