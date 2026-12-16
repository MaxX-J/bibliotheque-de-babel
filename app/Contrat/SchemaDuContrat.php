<?php

namespace App\Contrat;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;
use Symfony\Component\Yaml\Yaml;

/**
 * Vérifie une donnée contre un schéma du contrat d'API (docs/openapi.yaml, OpenAPI 3.1, donc
 * JSON Schema 2020-12). Sert à l'import d'un compte : le format du fichier d'export fait partie
 * du contrat commun, et un fichier hors contrat est refusé en entier.
 */
final class SchemaDuContrat
{
    private const ID = 'https://babel.contrat/openapi.json';

    // static : le fichier openapi.yaml n'est lu et préparé qu'une fois par processus.
    private static ?Validator $validateur = null;

    /**
     * @param  mixed  $donnees  décodées avec json_decode(..., false) : objets et tableaux distincts
     * @return list<array{champ: string|null, message: string}> vide si la donnée est conforme
     */
    public function verifier(mixed $donnees, string $schema, int $maxErreurs = 20): array
    {
        $validateur = self::validateur();
        $validateur->setMaxErrors($maxErreurs);

        // On valide contre un schéma nommé du contrat, par exemple #/components/schemas/Collection.
        $resultat = $validateur->validate($donnees, (object) ['$ref' => self::ID.'#/components/schemas/'.$schema]);

        if ($resultat->isValid()) {
            return [];
        }

        $erreurs = [];
        self::feuilles($resultat->error(), $erreurs);

        return array_slice($erreurs, 0, $maxErreurs);
    }

    /**
     * Le chemin d'une donnée, au format du contrat : marque_pages[3].adresse.
     *
     * @param  array<int, string|int>  $chemin
     */
    public static function champ(array $chemin): ?string
    {
        $champ = '';

        foreach ($chemin as $segment) {
            $champ .= is_int($segment) || ctype_digit((string) $segment) ? "[{$segment}]" : ($champ === '' ? $segment : ".{$segment}");
        }

        return $champ === '' ? null : $champ;
    }

    /**
     * @param  list<array{champ: string|null, message: string}>  $erreurs
     */
    // Les erreurs forment un arbre : on ne garde que les feuilles, les erreurs précises.
    // Fonction récursive (elle s'appelle elle-même pour chaque sous-erreur).
    private static function feuilles(ValidationError $erreur, array &$erreurs): void
    {
        if ($erreur->subErrors() === []) {
            $erreurs[] = [
                'champ' => self::champ($erreur->data()->fullPath()),
                'message' => 'Hors contrat : '.(new ErrorFormatter)->formatErrorMessage($erreur),
            ];

            return;
        }

        foreach ($erreur->subErrors() as $sousErreur) {
            self::feuilles($sousErreur, $erreurs);
        }
    }

    private static function validateur(): Validator
    {
        if (self::$validateur === null) {
            // YAML -> tableau PHP -> JSON -> objets : le validateur JSON Schema veut des objets.
            $document = json_decode(json_encode(Yaml::parseFile(base_path('docs/openapi.yaml')), JSON_THROW_ON_ERROR), false, flags: JSON_THROW_ON_ERROR);

            $validateur = new Validator;
            $validateur->parser()->setDefaultDraftVersion('2020-12');
            $validateur->resolver()->registerRaw($document, self::ID);

            self::$validateur = $validateur;
        }

        return self::$validateur;
    }
}
