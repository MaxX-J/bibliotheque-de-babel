<?php

namespace App\Bibliotheque;

use App\Exceptions\ErreurApi;
use Babel\Moteur\Erreur\CodeErreur;
use Babel\Moteur\Erreur\Erreur;
use Babel\Moteur\Moteur;

/**
 * Une recherche dans notre bibliothèque (F2 après F3), pour la porte réseau comme pour
 * l'application web.
 *
 * Les contrôles se font dans cet ordre et s'arrêtent à la première erreur : mode, puis texte
 * vide, puis longueur. ERR_INVALID_ALPHABET ne peut pas sortir : on normalise avant le moteur.
 */
// Le service de recherche, partagé par la porte réseau (B2), la recherche de
// l'application et la recherche réseau : les mêmes règles partout, un seul code à tester.
final class Recherche
{
    public function __construct(private readonly Moteur $moteur) {}

    /**
     * @return array{texte_normalise: string, mode: string, adresse: string}
     *
     * @throws ErreurApi
     */
    // mixed : les valeurs arrivent brutes de la requête (null, nombre, tableau…) et sont
    // vérifiées ici une par une, dans l'ordre que demande le contrat.
    public function chercher(mixed $texte, mixed $mode): array
    {
        // Les modes : exact, bruit (le texte noyé dans du bruit) et page (une page entière).
        if (! is_string($mode) || ! in_array($mode, Moteur::MODES, true)) {
            throw self::erreur(CodeErreur::ModeInconnu, 'mode');
        }

        if ($texte !== null && ! is_string($texte)) {
            throw ErreurApi::une('ERR_INVALID_PARAMETER', 'texte', 'Le texte doit être une chaîne de caractères.', 422);
        }

        // Normaliser : minuscules, accents retirés, caractères hors alphabet retirés…
        // Pour qu'un même texte donne toujours la même adresse.
        $normalise = $mode === 'page'
            ? Normalisation::normaliserPage($texte ?? '')
            : Normalisation::normaliser($texte ?? '');

        // Après normalisation il ne reste rien (« !!! » par exemple) : ERR_EMPTY_QUERY.
        if ($normalise === '') {
            throw self::erreur(CodeErreur::RechercheVide, 'texte');
        }

        if ($mode === 'page' && strlen($normalise) !== Moteur::LONGUEUR_PAGE) {
            throw self::erreur(CodeErreur::LongueurDePage, 'texte');
        }

        if (strlen($normalise) > Moteur::LONGUEUR_PAGE) {
            throw self::erreur(CodeErreur::TexteTropLong, 'texte');
        }

        return [
            'texte_normalise' => $normalise,
            'mode' => $mode,
            // Le moteur calcule l'adresse de la page qui contient ce texte (calcul inverse de lire()).
            'adresse' => $this->moteur->chercher($normalise, $mode),
        ];
    }

    private static function erreur(CodeErreur $code, string $champ): ErreurApi
    {
        return new ErreurApi([(new Erreur($code, $champ))->versTableau()], 422);
    }
}
