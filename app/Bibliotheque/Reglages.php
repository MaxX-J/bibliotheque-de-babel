<?php

namespace App\Bibliotheque;

use App\Models\Reglage;

/**
 * Les réglages de la bibliothèque, en paires clé/valeur (règle 22).
 * Jamais la clé du moteur ni le jeton réseau : ils restent dans la configuration du serveur.
 */
// Une façade simple sur la table reglages : le reste du code appelle
// Reglages::inscriptionsOuvertes() sans connaître la table ni le format des valeurs.
final class Reglages
{
    public const INSCRIPTIONS_OUVERTES = 'inscriptions_ouvertes';

    public const QUOTA_PAR_MINUTE = 'quota_par_minute';

    /**
     * Le quota de l'API publique, par minute et par adresse IP (A10). Le contrat impose au
     * moins 60 ; sans réglage, la valeur du .env.
     */
    public static function quotaParMinute(): int
    {
        // max(60, …) : même si quelqu'un met moins dans la base, jamais en dessous de 60.
        return max(60, (int) self::lire(self::QUOTA_PAR_MINUTE, (string) config('bibliotheque.quota_par_minute')));
    }

    public static function inscriptionsOuvertes(): bool
    {
        return self::lire(self::INSCRIPTIONS_OUVERTES, '1') === '1';
    }

    public static function ouvrirLesInscriptions(bool $ouvertes): void
    {
        self::ecrire(self::INSCRIPTIONS_OUVERTES, $ouvertes ? '1' : '0');
    }

    public static function lire(string $cle, string $defaut): string
    {
        // find() renvoie null si le réglage n'existe pas ; ?? s'applique alors à toute
        // l'expression (->valeur sur null ne plante pas à gauche d'un ??) et donne le défaut.
        return Reglage::query()->find($cle)->valeur ?? $defaut;
    }

    public static function ecrire(string $cle, string $valeur): void
    {
        // updateOrCreate : met à jour la ligne de cette clé, ou la crée si elle n'existe pas.
        Reglage::query()->updateOrCreate(['cle' => $cle], ['valeur' => $valeur]);
    }
}
