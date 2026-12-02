<?php

namespace Database\Seeders;

use App\Bibliotheque\Validation;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\Utilisateur;
use Babel\Moteur\Moteur;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Une collection publique de démonstration : le testeur de conformité en exige au moins une
 * (GET /collections/{id}). Elle appartient à un compte « bibliothecaire » sans mot de passe
 * connu, qui ne sert qu'à porter la collection.
 *
 * php artisan db:seed --class=DemonstrationSeeder (après bibliotheque:installer)
 */
class DemonstrationSeeder extends Seeder
{
    public function run(Moteur $moteur): void
    {
        $locale = Bibliotheque::locale();

        $bibliothecaire = Utilisateur::query()->firstOrCreate(
            ['pseudo' => 'bibliothecaire'],
            ['email' => 'bibliothecaire@'.$locale->identifiant.'.invalid', 'mot_de_passe_hache' => Str::random(64), 'role' => 'membre'],
        );

        $collection = Collection::query()->firstOrCreate(
            ['utilisateur_id' => $bibliothecaire->id, 'nom' => 'Les premières pages'],
            ['description' => 'Le tout début de la bibliothèque, et une page qui lui souhaite la bienvenue.', 'est_publique' => true],
        );

        if ($collection->pages()->exists()) {
            return;
        }

        $adresses = [
            '0-w1-s1-v1:1',
            '0-w1-s1-v1:2',
            $moteur->chercher('bienvenue dans la bibliotheque de babel', 'exact'),
        ];

        foreach ($adresses as $i => $adresse) {
            CollectionPage::query()->create([
                'collection_id' => $collection->id,
                'position' => $i + 1,
                'adresse_id' => Adresse::enregistrer($locale, Validation::valider($adresse)->adresse)->id,
            ]);
        }
    }
}
