<?php

namespace App\Http\Requetes;

use App\Exceptions\ErreurApi;
use Illuminate\Http\Request;

/**
 * Les paramètres lot (à partir de 1) et taille (1 à 50, 20 par défaut) des listes.
 * Mal écrits ou hors limites, ils sont refusés (ERR_INVALID_PARAMETER), toutes les erreurs d'un coup.
 */
// final : personne n'en hérite. readonly : une fois créée, lot et taille ne changent plus.
final readonly class Pagination
{
    public const TAILLE_MAX = 50;

    public const TAILLE_PAR_DEFAUT = 20;

    // Constructeur privé : on passe obligatoirement par depuis(), qui valide les valeurs.
    private function __construct(
        public int $lot,
        public int $taille,
    ) {}

    /**
     * @throws ErreurApi
     */
    public static function depuis(Request $request): self
    {
        // On vérifie les deux paramètres avant de répondre, pour renvoyer les deux erreurs ensemble.
        $erreurs = [];
        $lot = self::entier($request->query('lot'), 1, PHP_INT_MAX, 1);
        $taille = self::entier($request->query('taille'), 1, self::TAILLE_MAX, self::TAILLE_PAR_DEFAUT);

        if ($lot === null) {
            $erreurs[] = ['code' => 'ERR_INVALID_PARAMETER', 'champ' => 'lot', 'message' => 'Le lot doit être un entier supérieur ou égal à 1.'];
        }
        if ($taille === null) {
            $erreurs[] = ['code' => 'ERR_INVALID_PARAMETER', 'champ' => 'taille', 'message' => 'La taille doit être comprise entre 1 et 50.'];
        }
        if ($erreurs !== []) {
            throw new ErreurApi($erreurs, 422);
        }

        return new self($lot, $taille);
    }

    /**
     * Seulement la taille (GET /pages-populaires).
     *
     * @throws ErreurApi
     */
    public static function taille(Request $request): int
    {
        return self::entier($request->query('taille'), 1, self::TAILLE_MAX, self::TAILLE_PAR_DEFAUT)
            ?? throw ErreurApi::une('ERR_INVALID_PARAMETER', 'taille', 'La taille doit être comprise entre 1 et 50.', 422);
    }

    public function decalage(): int
    {
        // Le nombre de lignes à sauter : lot 1 -> 0, lot 2 -> taille, lot 3 -> 2 x taille…
        // C'est l'OFFSET de la requête SQL.
        return ($this->lot - 1) * $this->taille;
    }

    private static function entier(mixed $brut, int $min, int $max, int $defaut): ?int
    {
        // Paramètre absent : la valeur par défaut.
        if ($brut === null) {
            return $defaut;
        }
        // Un entier écrit simplement : pas de signe, pas de 0 devant, pas de décimale,
        // et 18 chiffres au plus pour ne pas dépasser la taille d'un entier PHP.
        if (! is_string($brut) || preg_match('/\A[1-9][0-9]{0,17}\z/', $brut) !== 1) {
            return null;
        }

        $valeur = (int) $brut;

        return $valeur >= $min && $valeur <= $max ? $valeur : null;
    }
}
