<?php

namespace App\Policies;

/**
 * Droits sur un objet App\Models\Annotation : réservé à son auteur, voir PolitiqueDuProprietaire.
 * Laravel trouve cette Policy tout seul, par son nom.
 */
// Laravel trouve cette Policy tout seul grâce au nom (découverte automatique) :
// App\Models\Annotation -> App\Policies\AnnotationPolicy. Gate::authorize('delete', $annotation) l'appelle.
// Toute la logique est dans PolitiqueDuProprietaire : ici, seulement le message de la 404.
class AnnotationPolicy extends PolitiqueDuProprietaire
{
    protected function introuvable(): string
    {
        return 'Cette annotation n\'existe pas.';
    }
}
