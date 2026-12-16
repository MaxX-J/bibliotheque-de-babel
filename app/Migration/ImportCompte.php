<?php

namespace App\Migration;

use App\Bibliotheque\Validation;
use App\Contrat\SchemaDuContrat;
use App\Exceptions\ErreurApi;
use App\Jobs\ConvertirAdressesImportees;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\MarquePage;
use App\Models\Utilisateur;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Importer le fichier d'export d'une autre bibliothèque (M12, règle 20, livrable 4 « La
 * migration d'un compte »). Le fichier est vérifié en entier avant tout ; seuls les
 * marque-pages, les collections et les annotations sont recréés, privés. Chaque adresse qui
 * désigne une autre bibliothèque garde son origine et sera convertie en tâche de fond.
 *
 * Les formes ci-dessous sont celles du schéma ExportCompte du contrat, contre lequel le
 * fichier est vérifié avant d'être lu.
 *
 * @phpstan-type PageImportee object{position: int, bibliotheque: string, adresse: string}
 * @phpstan-type MarquePageImporte object{bibliotheque: string, adresse: string, titre: string|null, cree_le: string}
 * @phpstan-type CollectionImportee object{nom: string, description: string, cree_le: string, pages: list<PageImportee>}
 * @phpstan-type AnnotationImportee object{bibliotheque: string, adresse: string, contenu: string, cree_le: string, maj_le: string}
 * @phpstan-type FichierImporte object{marque_pages: list<MarquePageImporte>, collections: list<CollectionImportee>, annotations: list<AnnotationImportee>}
 */
final class ImportCompte
{
    public const TAILLE_MAX = 10 * 1024 * 1024;

    public function __construct(private readonly SchemaDuContrat $contrat) {}

    /**
     * @return array{importes: array{marque_pages: int, collections: int, annotations: int}, fusionnes: int, a_convertir: int}
     *
     * @throws ErreurApi 422 ERR_INVALID_IMPORT, une erreur par problème, rien n'est importé
     */
    public function importer(Utilisateur $membre, string $brut): array
    {
        // Tout le fichier est vérifié AVANT d'écrire quoi que ce soit : un fichier hors contrat
        // est refusé en entier (422), rien n'est importé à moitié.
        $fichier = $this->verifier($brut);
        $bilan = ['importes' => ['marque_pages' => 0, 'collections' => 0, 'annotations' => 0], 'fusionnes' => 0, 'a_convertir' => 0];

        // Une transaction : si une ligne échoue, toutes les autres sont annulées.
        // &$bilan : passé par référence, pour que la fonction puisse remplir le bilan.
        DB::transaction(function () use ($membre, $fichier, &$bilan) {
            foreach ($fichier->marque_pages as $importe) {
                // L'adresse est enregistrée dans sa bibliothèque d'ORIGINE, marquée à convertir si ce n'est pas la nôtre.
                [$adresse, $aConvertir] = $this->adresse($importe->bibliotheque, $importe->adresse);
                $existant = MarquePage::query()->where('utilisateur_id', $membre->id)->where('adresse_id', $adresse->id)->first();

                // Deux marque-pages sur la même page sont fusionnés (règle 20).
                if ($existant !== null) {
                    $bilan['fusionnes']++;
                    if ($existant->titre === null && $importe->titre !== null) {
                        $existant->update(['titre' => mb_substr($importe->titre, 0, 120)]);
                    }

                    continue;
                }

                $marquePage = new MarquePage([
                    'utilisateur_id' => $membre->id,
                    'adresse_id' => $adresse->id,
                    'titre' => $importe->titre !== null ? mb_substr($importe->titre, 0, 120) : null,
                    'a_convertir' => $aConvertir,
                ]);
                // forceFill : on garde la date de création d'origine (cree_le n'est pas dans Fillable).
                $marquePage->forceFill(['cree_le' => Carbon::parse($importe->cree_le)])->save();
                $bilan['importes']['marque_pages']++;
                $bilan['a_convertir'] += (int) $aConvertir;
            }

            foreach ($fichier->collections as $importee) {
                $collection = new Collection([
                    'utilisateur_id' => $membre->id,
                    'nom' => mb_substr($importee->nom, 0, 120),
                    'description' => $importee->description !== '' ? $importee->description : null,
                    // Tout ce qui est importé arrive privé : le membre choisit ensuite ce qu'il republie ici.
                    'est_publique' => false,
                ]);
                $collection->forceFill(['cree_le' => Carbon::parse($importee->cree_le)])->save();
                $bilan['importes']['collections']++;

                $pages = $importee->pages;
                // <=> (opérateur « vaisseau spatial ») : -1, 0 ou 1, pour trier par position.
                usort($pages, fn ($a, $b) => $a->position <=> $b->position);

                foreach ($pages as $i => $page) {
                    [$adresse, $aConvertir] = $this->adresse($page->bibliotheque, $page->adresse);
                    CollectionPage::query()->create([
                        'collection_id' => $collection->id,
                        'position' => $i + 1,
                        'adresse_id' => $adresse->id,
                        'a_convertir' => $aConvertir,
                    ]);
                    $bilan['a_convertir'] += (int) $aConvertir;
                }
            }

            foreach ($fichier->annotations as $importee) {
                [$adresse, $aConvertir] = $this->adresse($importee->bibliotheque, $importee->adresse);
                $membre->annotations()->make([
                    'adresse_id' => $adresse->id,
                    'contenu' => $importee->contenu,
                    'est_publique' => false,
                    'a_convertir' => $aConvertir,
                ])->forceFill(['cree_le' => Carbon::parse($importee->cree_le), 'maj_le' => Carbon::parse($importee->maj_le)])->save();
                $bilan['importes']['annotations']++;
                $bilan['a_convertir'] += (int) $aConvertir;
            }
        });

        if ($bilan['a_convertir'] > 0) {
            // La conversion part en tâche de fond : la réponse 202 n'attend pas les autres bibliothèques.
            ConvertirAdressesImportees::dispatch($membre->id);
        }

        return $bilan;
    }

    /**
     * Le fichier entier : taille, JSON, schéma ExportCompte du contrat, puis chaque adresse
     * importée contrôlée par valider (F5), qui connaît le dernier hexagone.
     *
     * @return FichierImporte
     */
    private function verifier(string $brut): object
    {

        if (strlen($brut) > self::TAILLE_MAX) {
            throw self::refus([['champ' => null, 'message' => 'Le fichier dépasse 10 Mo.']]);
        }

        try {
            // JSON_THROW_ON_ERROR : un JSON invalide lève une exception au lieu de renvoyer null.
            $fichier = json_decode($brut, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw self::refus([['champ' => null, 'message' => 'Le fichier n\'est pas du JSON valide.']]);
        }

        // Le format du fichier est un schéma du contrat commun : toutes les bibliothèques
        // produisent et acceptent le même fichier.
        $erreurs = $this->contrat->verifier($fichier, 'ExportCompte');

        if ($erreurs === []) {
            $aVerifier = [];
            foreach ($fichier->marque_pages as $i => $m) {
                $aVerifier["marque_pages[{$i}].adresse"] = $m->adresse;
            }
            foreach ($fichier->collections as $i => $c) {
                foreach ($c->pages as $j => $p) {
                    $aVerifier["collections[{$i}].pages[{$j}].adresse"] = $p->adresse;
                }
            }
            foreach ($fichier->annotations as $i => $a) {
                $aVerifier["annotations[{$i}].adresse"] = $a->adresse;
            }

            foreach ($aVerifier as $champ => $adresse) {
                if (! Validation::valider($adresse)->estValide()) {
                    $erreurs[] = ['champ' => $champ, 'message' => 'Cette adresse n\'existe pas dans la bibliothèque.'];
                }
            }
        }

        if ($erreurs !== []) {
            throw self::refus(array_slice($erreurs, 0, 20));
        }

        return $fichier;
    }

    /**
     * L'adresse enregistrée dans sa bibliothèque d'origine. Une bibliothèque inconnue (fermée,
     * ou pas encore vue dans l'annuaire) est notée sans URL : l'annuaire la complétera.
     *
     * @return array{Adresse, bool} l'adresse, et si elle est à convertir
     */
    private function adresse(string $identifiant, string $ecriture): array
    {
        // firstOrCreate : une bibliothèque qu'on ne connaît pas encore est ajoutée sans URL.
        $bibliotheque = Bibliotheque::query()->firstOrCreate(
            ['identifiant' => $identifiant],
            ['nom' => $identifiant, 'url_actuelle' => '', 'est_locale' => false, 'etat' => 'inconnu'],
        );

        return [Adresse::enregistrer($bibliotheque, Validation::valider($ecriture)->adresse), ! $bibliotheque->est_locale];
    }

    /**
     * @param  array<int, array{champ: string|null, message: string}>  $erreurs
     */
    private static function refus(array $erreurs): ErreurApi
    {
        return new ErreurApi(array_values(array_map(
            fn (array $e) => ['code' => 'ERR_INVALID_IMPORT', 'champ' => $e['champ'], 'message' => $e['message']],
            $erreurs,
        )), 422);
    }
}
