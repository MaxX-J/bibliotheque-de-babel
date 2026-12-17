<?php

namespace App\Administration;

use App\Models\Utilisateur;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Gérer les comptes (A2, A3). Un administrateur ne peut ni se suspendre ni se supprimer
 * lui-même : la bibliothèque garderait sinon peut-être zéro administrateur.
 */
// Les actions de l'administrateur sur les comptes (back-office). Gardées hors de Filament
// pour être testables seules et réutilisables.
final class Comptes
{
    public function suspendre(Utilisateur $compte, Utilisateur $admin): void
    {
        // Un administrateur ne peut pas se suspendre lui-même (il perdrait l'accès au back-office).
        self::pasSoiMeme($compte, $admin, 'suspendre');

        DB::transaction(function () use ($compte) {
            // Suspendre = dater. Le middleware CompteActif refusera ensuite toute action (403).
            $compte->forceFill(['suspendu_le' => now()])->save();
            // Les sessions ouvertes ne servent plus à rien : on les ferme.
            $compte->tokens()->delete();
        });
    }

    public function retablir(Utilisateur $compte): void
    {
        $compte->forceFill(['suspendu_le' => null])->save();
    }

    public function promouvoir(Utilisateur $compte): void
    {
        // forceFill : role est rempli par le serveur, jamais par une requête de membre.
        $compte->forceFill(['role' => 'admin'])->save();
    }

    /**
     * Ses données partent avec lui ; ses signalements restent, sans auteur (règle 19).
     */
    public function supprimer(Utilisateur $compte, Utilisateur $admin): void
    {
        self::pasSoiMeme($compte, $admin, 'supprimer');

        DB::transaction(function () use ($compte) {
            $compte->tokens()->delete();
            $compte->delete();
        });
    }

    private static function pasSoiMeme(Utilisateur $compte, Utilisateur $admin, string $action): void
    {
        if ($compte->is($admin)) {
            throw new RuntimeException("Un administrateur ne peut pas se {$action} lui-même.");
        }
    }
}
