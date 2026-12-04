<?php

use App\Models\Utilisateur;
use Illuminate\Support\Facades\Broadcast;

/*
 * Canal privé d'un utilisateur, pour les événements qui ne regardent que lui.
 * La recherche réseau, elle, publie sur le canal public recherche-reseau.{identifiant}
 * (contrat, V15) : il ne passe pas par ici.
 */
Broadcast::channel('App.Models.Utilisateur.{id}', function (Utilisateur $utilisateur, string $id) {
    return (string) $utilisateur->id === $id;
});
