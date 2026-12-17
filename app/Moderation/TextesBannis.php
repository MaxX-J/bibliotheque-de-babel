<?php

namespace App\Moderation;

use App\Bibliotheque\Normalisation;
use App\Bibliotheque\Validation;
use App\Jobs\ReverifierPublications;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Babel\Moteur\Moteur;
use RuntimeException;

/**
 * Les textes bannis (A5, A7, règles 16 à 18, livrable 3 « Comment un texte banni masque ce
 * qui est publié »). Appliquer un texte ne supprime rien : les pages restent lisibles, on
 * marque les adresses enregistrées qui le contiennent et ce qui est publié vers elles n'est
 * plus montré au public.
 */
final class TextesBannis
{
    public function __construct(private readonly Moteur $moteur) {}

    /**
     * A5 : déclarer un texte banni ici. Il est normalisé et appliqué tout de suite.
     *
     * @throws RuntimeException si le texte est vide une fois normalisé, trop long, ou déjà banni
     */
    public function declarer(string $texte, ?string $motif): TexteBanni
    {
        // Le texte banni est normalisé comme une recherche : il sera trouvé dans les pages
        // sous la même forme (minuscules, sans accents…).
        $normalise = Normalisation::normaliser($texte);

        if ($normalise === '' || strlen($normalise) > Moteur::LONGUEUR_PAGE) {
            throw new RuntimeException('Le texte doit faire de 1 à 3 200 caractères une fois normalisé.');
        }

        // L'empreinte SHA-256 (colonne unique) repère un texte déjà connu, par exemple relevé chez un pair.
        $existant = TexteBanni::query()->where('empreinte', hash('sha256', $normalise))->first();

        if ($existant !== null && $existant->statut === 'applique') {
            throw new RuntimeException('Ce texte est déjà banni.');
        }

        // new TexteBanni([...]) : un modèle en mémoire, enregistré seulement au save().
        $texteBanni = $existant ?? new TexteBanni(['texte' => $normalise, 'empreinte' => hash('sha256', $normalise)]);
        $texteBanni->fill([
            'motif' => $motif !== null && trim($motif) !== '' ? trim($motif) : $texteBanni->motif,
            // Un texte relevé chez un pair puis déclaré ici reste d'origine du pair : on ne
            // republie que nos propres décisions (livrable 4, modération en réseau, étape 6).
            'origine_id' => $texteBanni->origine_id ?? Bibliotheque::locale()->id,
            'statut' => 'applique',
        ]);
        $texteBanni->save();

        $this->appliquer($texteBanni);

        return $texteBanni;
    }

    /**
     * A5 et A7 : appliquer chez nous. Étape 1 : chercher le texte (exact et bruit) et marquer
     * ces adresses si elles sont enregistrées. Étape 2 : revérifier en tâche de fond tout ce
     * qui est publié.
     */
    public function appliquer(TexteBanni $texteBanni): void
    {
        $texteBanni->forceFill(['statut' => 'applique', 'decide_le' => now()])->save();
        $locale = Bibliotheque::locale();

        foreach (['exact', 'bruit'] as $mode) {
            // Le moteur donne l'adresse de LA page qui contient ce texte (une par mode). Si un membre
            // a déjà publié quelque chose sur cette page, sa ligne dans adresses est marquée.
            $adresse = Validation::valider($this->moteur->chercher($texteBanni->texte, $mode))->adresse;

            Adresse::query()
                ->where('bibliotheque_id', $locale->id)
                ->where('empreinte', Adresse::empreinteDe($adresse))
                ->whereNull('texte_banni_id')
                ->update(['texte_banni_id' => $texteBanni->id]);
        }

        // Étape 2, en tâche de fond : relire toutes les pages publiées pour y chercher le texte
        // (il peut apparaître dans bien d'autres pages que celles données par le moteur).
        ReverifierPublications::dispatch();
    }

    /**
     * A7 : ne pas appliquer un texte proposé par un pair.
     */
    public function rejeter(TexteBanni $texteBanni): void
    {
        $texteBanni->forceFill(['statut' => 'rejete', 'decide_le' => now()])->save();
    }

    /**
     * A5 : lever un bannissement. Le texte passe à « rejete » et n'est plus publié ; ses
     * marques sont retirées et les pages concernées sont revérifiées contre les autres textes.
     */
    public function lever(TexteBanni $texteBanni): void
    {
        $this->rejeter($texteBanni);
        // Un seul UPDATE : toutes les pages marquées par ce texte sont libérées.
        Adresse::query()->where('texte_banni_id', $texteBanni->id)->update(['texte_banni_id' => null]);

        ReverifierPublications::dispatch();
    }
}
