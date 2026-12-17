<?php

namespace App\Moderation;

use App\Bibliotheque\Adresse as AdresseValide;
use App\Bibliotheque\Validation;
use App\Exceptions\ErreurApi;
use App\Models\Adresse;
use App\Models\TexteBanni;
use App\Reseau\ClientPair;
use Babel\Moteur\Moteur;

/**
 * Vérifie une page désignée contre les textes bannis appliqués (livrable 3, « Comment un
 * texte banni masque ce qui est publié », étape 3 ; règle 18).
 *
 * On lit la page (ici avec le moteur, ailleurs chez son pair) et on y cherche chaque texte
 * banni appliqué : le premier trouvé marque l'adresse. Rien n'est supprimé, la page reste
 * lisible ; ce qui est publié vers elle n'est plus montré au public.
 *
 * Une page d'une autre bibliothèque qui ne répond pas reste non vérifiée : elle sera revue
 * au passage suivant (étape 2, tâche de fond).
 */
final class VerificationTextesBannis
{
    public function __construct(
        private readonly Moteur $moteur,
        private readonly ClientPair $pairs,
    ) {}

    /**
     * Une page, ou un livre entier : pour un livre, les 410 pages sont vérifiées et c'est
     * l'adresse du livre qui est marquée (étape 4).
     */
    public function verifier(Adresse $adresse): void
    {
        // Déjà marquée : rien à faire.
        if ($adresse->texte_banni_id !== null) {
            return;
        }

        // get(['id', 'texte']) : seulement ces deux colonnes.
        $textes = TexteBanni::query()->where('statut', 'applique')->orderBy('id')->get(['id', 'texte']);

        if ($textes->isEmpty()) {
            return;
        }

        foreach ($this->lire($adresse) as $page) {
            // first(fonction) : le premier texte banni présent dans la page, ou null.
            $trouve = $textes->first(fn (TexteBanni $texte) => str_contains($page, $texte->texte));

            if ($trouve !== null) {
                $adresse->update(['texte_banni_id' => $trouve->id]);

                return;
            }
        }
    }

    /**
     * Le texte de la page, ou des 410 pages du livre ; rien si le pair ne répond pas.
     *
     * @return list<string>
     */
    private function lire(Adresse $adresse): array
    {
        $valeur = $adresse->valeur();
        $pages = $valeur->estUnLivre()
            ? array_map(
                fn (int $page) => (string) new AdresseValide($valeur->hexagone, $valeur->mur, $valeur->etagere, $valeur->volume, $page),
                // range(1, 410) : les numéros de toutes les pages du livre.
                range(1, Moteur::PAGES),
            )
            : [(string) $valeur];

        // Le dernier hexagone ne contient qu'une page : on ne lit que les pages qui existent.
        $pages = array_values(array_filter($pages, fn (string $page) => Validation::valider($page)->estValide()));

        if ($adresse->bibliotheque->est_locale) {
            return array_map(fn (string $page) => $this->moteur->lire($page), $pages);
        }

        try {
            return $valeur->estUnLivre()
                ? array_values($this->pairs->lirePages($adresse->bibliotheque, $pages))
                : [$this->pairs->lirePage($adresse->bibliotheque, $pages[0])];
        } catch (ErreurApi) {
            return [];
        }
    }
}
