<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Une erreur du contrat d'API : une liste d'erreurs { code, champ, message } et un statut HTTP.
 */
// L'exception de toute l'API. On la lance (throw) n'importe où, et Laravel appelle sa
// méthode render() pour fabriquer la réponse : { "erreurs": [ { code, champ, message } ] }.
// Le contrôleur n'a donc jamais à fabriquer une réponse d'erreur à la main.
class ErreurApi extends RuntimeException
{
    /**
     * @param  list<array{code: string, champ: string|null, message: string}>  $erreurs
     * @param  array<string, string|int>  $entetes
     */
    public function __construct(
        // Promotion de propriétés : ces paramètres deviennent des propriétés publiques en
        // lecture seule (readonly), remplies une fois pour toutes.
        public readonly array $erreurs,
        public readonly int $statut,
        public readonly array $entetes = [],
    ) {
        // Le message de l'exception (pour les logs) : la liste des codes, par exemple « ERR_NOT_FOUND ».
        parent::__construct(implode(', ', array_column($erreurs, 'code')));
    }

    /**
     * @param  array<string, string|int>  $entetes
     */
    // Des « constructeurs nommés » : ErreurApi::introuvable(), ErreurApi::doublon()…
    // se lisent mieux que new ErreurApi([...], 404) et gardent les codes au même endroit.
    public static function une(string $code, ?string $champ, string $message, int $statut, array $entetes = []): self
    {
        return new self([['code' => $code, 'champ' => $champ, 'message' => $message]], $statut, $entetes);
    }

    /**
     * Des erreurs d'adresse ou de recherche : 404 s'il ne reste que des ERR_OUT_OF_BOUNDS
     * (l'adresse est bien écrite, la page n'existe pas), 422 dès qu'une erreur de forme y figure.
     *
     * @param  list<array{code: string, champ: string|null, message: string}>  $erreurs
     */
    public static function depuisListe(array $erreurs): self
    {
        $seulementHorsLimites = array_filter($erreurs, fn (array $erreur) => $erreur['code'] !== 'ERR_OUT_OF_BOUNDS') === [];

        return new self($erreurs, $seulementHorsLimites ? 404 : 422);
    }

    public static function identifiantsIncorrects(): self
    {
        return self::une('ERR_INVALID_CREDENTIALS', null, 'Email ou mot de passe incorrect.', 401);
    }

    // 409 Conflict : la ressource existe déjà (pseudo pris, marque-page déjà posé…).
    public static function doublon(string $champ, string $message): self
    {
        return self::une('ERR_ALREADY_EXISTS', $champ, $message, 409);
    }

    public static function compteSuspendu(): self
    {
        return self::une('ERR_ACCOUNT_SUSPENDED', null, 'Ce compte est suspendu.', 403);
    }

    public static function introuvable(?string $champ = null, string $message = 'Cette ressource n\'existe pas.'): self
    {
        return self::une('ERR_NOT_FOUND', $champ, $message, 404);
    }

    // Laravel appelle render() automatiquement quand l'exception n'est pas attrapée.
    public function render(): JsonResponse
    {
        return response()->json(['erreurs' => $this->erreurs], $this->statut, $this->entetes);
    }
}
