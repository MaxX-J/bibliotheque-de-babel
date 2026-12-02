<?php

namespace Tests\Feature\App;

use App\Bibliotheque\Validation;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\Utilisateur;
use App\Models\Vote;
use Babel\Moteur\Moteur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as RequeteHttp;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\VerifieLeContrat;
use Tests\TestCase;

/**
 * Migrer son compte : exporter (M11), importer ailleurs et convertir les adresses (M12).
 */
class MigrationCompteTest extends TestCase
{
    use RefreshDatabase;
    use VerifieLeContrat;

    private Bibliotheque $ici;

    private Utilisateur $moi;

    /** @var array<string, string> */
    private array $entetes;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->ici = Bibliotheque::factory()->locale()->create();
        $this->moi = Utilisateur::factory()->create(['pseudo' => 'lectrice', 'email' => 'lectrice@exemple.test']);
        $this->entetes = ['Authorization' => 'Bearer '.$this->moi->createToken('test')->plainTextToken];
    }

    private function adresse(string $ecriture, ?Bibliotheque $bibliotheque = null): Adresse
    {
        return Adresse::enregistrer($bibliotheque ?? $this->ici, Validation::valider($ecriture)->adresse);
    }

    private function importer(mixed $fichier): TestResponse
    {
        return $this->call('POST', '/api/v1/app/moi/import', [], [], [], $this->transformHeadersToServerVars($this->entetes + ['Content-Type' => 'application/json', 'Accept' => 'application/json']), is_string($fichier) ? $fichier : json_encode($fichier));
    }

    /**
     * Un fichier venu de la bibliothèque « ancienne », avec une page d'une troisième bibliothèque.
     *
     * @return array<string, mixed>
     */
    private static function fichier(array $remplacements = []): array
    {
        $date = '2026-11-20T14:05:00+00:00';

        return $remplacements + [
            'format' => 'babel-export/v1',
            'exporte_le' => $date,
            'bibliotheque' => 'ancienne',
            'profil' => ['pseudo' => 'lectrice', 'email' => 'lectrice@ancienne.test', 'cree_le' => $date],
            'marque_pages' => [
                ['bibliotheque' => 'ancienne', 'adresse' => '0-w1-s1-v1:1', 'titre' => 'Le début', 'cree_le' => $date],
                ['bibliotheque' => 'ici', 'adresse' => 'babel-w2-s3-v17:204', 'titre' => null, 'cree_le' => $date],
            ],
            'collections' => [[
                'nom' => 'Ma collection', 'description' => '', 'est_publique' => true, 'cree_le' => $date,
                'pages' => [
                    ['position' => 2, 'bibliotheque' => 'ancienne', 'adresse' => '0-w1-s1-v1:3'],
                    ['position' => 1, 'bibliotheque' => 'ancienne', 'adresse' => '0-w1-s1-v1:2'],
                ],
            ]],
            'annotations' => [
                ['bibliotheque' => 'ancienne', 'adresse' => '0-w1-s1-v1:1', 'contenu' => 'Une note', 'est_publique' => true, 'cree_le' => $date, 'maj_le' => $date],
            ],
            'votes' => [['bibliotheque' => 'ancienne', 'adresse' => '0-w1-s1-v1:1', 'valeur' => 1, 'cree_le' => $date]],
            'recherches' => [['texte' => 'bonjour', 'mode' => 'exact', 'portee' => 'locale', 'cree_le' => $date]],
            'liens_courts' => [['slug' => 'abcd123', 'cible' => ['type' => 'collection', 'collection' => 0], 'passage' => null, 'visites' => 3, 'expire_le' => null, 'cree_le' => $date]],
        ];
    }

    // ---------------------------------------------------------------- export (M11)

    public function test_exporter_mes_donnees(): void
    {
        $voisine = Bibliotheque::factory()->create(['identifiant' => 'voisine']);
        $autre = Utilisateur::factory()->create();
        MarquePage::query()->create(['utilisateur_id' => $this->moi->id, 'adresse_id' => $this->adresse('0-w1-s1-v1:1')->id, 'titre' => 'Ici']);
        MarquePage::query()->create(['utilisateur_id' => $this->moi->id, 'adresse_id' => $this->adresse('0-w1-s1-v1:1', $voisine)->id]);
        $collection = Collection::query()->create(['utilisateur_id' => $this->moi->id, 'nom' => 'Publique', 'est_publique' => true]);
        CollectionPage::query()->create(['collection_id' => $collection->id, 'position' => 1, 'adresse_id' => $this->adresse('0-w1-s1-v1:2')->id]);
        $collectionDeLAutre = Collection::query()->create(['utilisateur_id' => $autre->id, 'nom' => 'Pas à moi', 'est_publique' => true]);
        Annotation::query()->create(['utilisateur_id' => $this->moi->id, 'adresse_id' => $this->adresse('0-w1-s1-v1:1')->id, 'contenu' => 'Note', 'est_publique' => false]);
        Vote::query()->create(['utilisateur_id' => $this->moi->id, 'adresse_id' => $this->adresse('0-w1-s1-v1:1')->id, 'valeur' => -1]);
        Recherche::query()->create(['utilisateur_id' => $this->moi->id, 'texte' => 'bonjour', 'mode' => 'bruit', 'portee' => 'reseau']);
        LienCourt::query()->create(['slug' => 'versPage', 'utilisateur_id' => $this->moi->id, 'adresse_id' => $this->adresse('0-w1-s1-v1')->id]);
        LienCourt::query()->create(['slug' => 'versColl', 'utilisateur_id' => $this->moi->id, 'collection_id' => $collection->id]);
        LienCourt::query()->create(['slug' => 'autreCol', 'utilisateur_id' => $this->moi->id, 'collection_id' => $collectionDeLAutre->id]);

        $reponse = $this->getJson('/api/v1/app/moi/export', $this->entetes)->assertOk();

        $this->assertConformeAuSchema($reponse, 'ExportCompte');
        $reponse->assertHeader('Content-Disposition', 'attachment; filename="babel-export-ici-'.now()->format('Y-m-d').'.json"')
            ->assertJsonPath('format', 'babel-export/v1')
            ->assertJsonPath('bibliotheque', 'ici')
            ->assertJsonPath('profil.email', 'lectrice@exemple.test')
            ->assertJsonPath('marque_pages.1.bibliotheque', 'voisine')
            ->assertJsonPath('collections.0.description', '')
            ->assertJsonPath('collections.0.pages.0.adresse', '0-w1-s1-v1:2')
            ->assertJsonPath('liens_courts.0.cible', ['type' => 'adresse', 'bibliotheque' => 'ici', 'adresse' => '0-w1-s1-v1'])
            ->assertJsonPath('liens_courts.1.cible', ['type' => 'collection', 'collection' => 0])
            ->assertJsonCount(2, 'liens_courts');
        $this->assertStringNotContainsString('mot_de_passe', $reponse->getContent());
    }

    public function test_l_export_exige_d_etre_connecte(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/app/moi/export')->assertUnauthorized();
        $this->postJson('/api/v1/app/moi/import', self::fichier())->assertUnauthorized();
        $this->getJson('/api/v1/app/moi/import')->assertUnauthorized();
    }

    // ---------------------------------------------------------------- import (M12)

    public function test_importer_recree_marque_pages_collections_et_annotations_en_prive(): void
    {
        $reponse = $this->importer(self::fichier())->assertStatus(202);

        $this->assertConformeAuSchema($reponse, 'ResultatImport');
        $reponse->assertExactJson([
            'importes' => ['marque_pages' => 2, 'collections' => 1, 'annotations' => 1],
            'fusionnes' => 0,
            'a_convertir' => 4,
        ]);

        $collection = Collection::query()->where('utilisateur_id', $this->moi->id)->sole();
        $this->assertFalse($collection->est_publique);
        $this->assertNull($collection->description);
        $this->assertSame(['0-w1-s1-v1:2', '0-w1-s1-v1:3'], $collection->pages()->with('adresse')->get()->map(fn ($p) => $p->adresse->ecriture())->all());
        $this->assertFalse(Annotation::query()->sole()->est_publique);
        $this->assertSame('2026-11-20', Annotation::query()->sole()->cree_le->toDateString());

        // Ni votes, ni recherches, ni liens courts : ils ne sont pas repris.
        $this->assertSame(0, Vote::query()->count() + Recherche::query()->count() + LienCourt::query()->count());

        // La bibliothèque d'origine, inconnue ici, est notée ; une page d'ici n'est pas à convertir.
        $this->assertSame('', Bibliotheque::query()->where('identifiant', 'ancienne')->value('url_actuelle'));
        $marquePages = $this->getJson('/api/v1/app/moi/marque-pages', $this->entetes)->json('elements');
        $this->assertSame([true, false], array_column(collect($marquePages)->sortBy('bibliotheque')->values()->all(), 'a_convertir'));

        $etat = $this->getJson('/api/v1/app/moi/import', $this->entetes)->assertOk();
        $this->assertConformeAuSchema($etat, 'EtatImport');
        $etat->assertJsonPath('a_convertir', 4);
        $this->assertNotNull($etat->json('derniere_tentative_le'));
    }

    public function test_importer_deux_fois_fusionne_les_marque_pages(): void
    {
        $this->importer(self::fichier())->assertStatus(202);

        $this->importer(self::fichier())->assertStatus(202)->assertJsonPath('fusionnes', 2)->assertJsonPath('importes.marque_pages', 0);

        $this->assertSame(2, MarquePage::query()->count());
    }

    public function test_la_conversion_retrouve_chaque_page_ici(): void
    {
        Bibliotheque::factory()->create(['identifiant' => 'ancienne', 'url_actuelle' => 'https://ancienne.exemple.test']);
        $moteur = $this->app->make(Moteur::class);
        $textes = [];
        Http::fake(['ancienne.exemple.test/api/v1/lectures' => function (RequeteHttp $requete) use (&$textes) {
            return Http::response(['bibliotheque' => 'ancienne', 'elements' => array_map(function (string $adresse) use (&$textes) {
                $textes[$adresse] = str_pad('page '.$adresse, 3200);
                $textes[$adresse] = preg_replace('/[^a-z ,.]/', ' ', $textes[$adresse]);

                return ['adresse' => $adresse, 'texte' => $textes[$adresse], 'erreurs' => null];
            }, $requete['adresses'])]);
        }]);

        $this->importer(self::fichier())->assertStatus(202)->assertJsonPath('a_convertir', 4);

        // La tâche de fond tourne tout de suite en test (file synchrone).
        $this->getJson('/api/v1/app/moi/import', $this->entetes)->assertJsonPath('a_convertir', 0);
        $attendue = fn (string $adresse) => $moteur->chercher($textes[$adresse], 'page');
        $marquePage = MarquePage::query()->where('titre', 'Le début')->sole();
        $this->assertSame($attendue('0-w1-s1-v1:1'), $marquePage->adresse->ecriture());
        $this->assertTrue($marquePage->adresse->bibliotheque->est_locale);
        $this->assertFalse($marquePage->a_convertir);
        $this->assertSame($attendue('0-w1-s1-v1:1'), Annotation::query()->sole()->adresse->ecriture());
        $this->assertSame(
            [$attendue('0-w1-s1-v1:2'), $attendue('0-w1-s1-v1:3')],
            CollectionPage::query()->orderBy('position')->with('adresse')->get()->map(fn ($p) => $p->adresse->ecriture())->all(),
        );
    }

    public function test_une_page_deja_gardee_ici_est_fusionnee_apres_conversion(): void
    {
        Bibliotheque::factory()->create(['identifiant' => 'ancienne', 'url_actuelle' => 'https://ancienne.exemple.test']);
        $texte = str_repeat('meme page. ', 290).str_repeat(' ', 10);
        Http::fake(['ancienne.exemple.test/*' => fn (RequeteHttp $r) => Http::response(['bibliotheque' => 'ancienne', 'elements' => array_map(
            fn (string $a) => ['adresse' => $a, 'texte' => $texte, 'erreurs' => null], $r['adresses'])])]);
        $ici = $this->app->make(Moteur::class)->chercher($texte, 'page');
        MarquePage::query()->create(['utilisateur_id' => $this->moi->id, 'adresse_id' => $this->adresse($ici)->id, 'titre' => 'Déjà là']);

        $fichier = self::fichier(['marque_pages' => [['bibliotheque' => 'ancienne', 'adresse' => '0-w1-s1-v1:1', 'titre' => 'Importé', 'cree_le' => '2026-11-20T14:05:00+00:00']], 'collections' => [], 'annotations' => []]);
        $this->importer($fichier)->assertStatus(202);

        $this->assertSame(['Déjà là'], MarquePage::query()->pluck('titre')->all());
    }

    public function test_une_origine_qui_ne_repond_pas_reste_a_convertir(): void
    {
        Bibliotheque::factory()->create(['identifiant' => 'ancienne', 'url_actuelle' => 'https://ancienne.exemple.test']);
        Http::fake(['ancienne.exemple.test/*' => Http::response('Oups', 500)]);

        $this->importer(self::fichier())->assertStatus(202);

        $this->getJson('/api/v1/app/moi/import', $this->entetes)->assertJsonPath('a_convertir', 4);
        // Réordonner la collection ne fait pas oublier qu'une page est à convertir.
        $collection = Collection::query()->sole();
        $this->putJson("/api/v1/app/moi/collections/{$collection->id}/pages", ['pages' => [
            ['bibliotheque' => 'ancienne', 'adresse' => '0-w1-s1-v1:3'],
            ['bibliotheque' => 'ancienne', 'adresse' => '0-w1-s1-v1:2'],
        ]], $this->entetes)->assertOk()->assertJsonPath('pages.0.a_convertir', true)->assertJsonPath('pages.1.a_convertir', true);
    }

    // ---------------------------------------------------------------- fichiers refusés

    public function test_un_fichier_hors_contrat_est_refuse_en_entier(): void
    {
        $fichier = self::fichier(['format' => 'babel-export/v2']);
        $fichier['marque_pages'][0]['adresse'] = '0-w04-s1-v1:1';

        $reponse = $this->importer($fichier)->assertUnprocessable();

        $this->assertConformeAuSchema($reponse, 'ReponseErreur');
        $champs = array_column($reponse->json('erreurs'), 'champ');
        $this->assertContains('format', $champs);
        $this->assertContains('marque_pages[0].adresse', $champs);
        $this->assertSame(['ERR_INVALID_IMPORT'], array_values(array_unique(array_column($reponse->json('erreurs'), 'code'))));
        $this->assertSame(0, MarquePage::query()->count() + Collection::query()->count() + Annotation::query()->count());
    }

    public function test_une_adresse_au_dela_de_la_derniere_page_est_refusee(): void
    {
        $dernier = gmp_strval(\App\Bibliotheque\Adresse::dernierHexagone(), 36);
        $fichier = self::fichier();
        $fichier['collections'][0]['pages'][1]['adresse'] = "{$dernier}-w1-s1-v1:2";

        $this->importer($fichier)->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'collections[0].pages[1].adresse');
        $this->assertSame(0, MarquePage::query()->count());
    }

    public function test_un_fichier_qui_n_est_pas_du_json_est_refuse(): void
    {
        $this->importer('{ pas du json')->assertUnprocessable()
            ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_IMPORT')
            ->assertJsonPath('erreurs.0.champ', null);
        $this->importer('[]')->assertUnprocessable()->assertJsonPath('erreurs.0.code', 'ERR_INVALID_IMPORT');
    }

    public function test_exporter_puis_importer_ailleurs(): void
    {
        MarquePage::query()->create(['utilisateur_id' => $this->moi->id, 'adresse_id' => $this->adresse('0-w1-s1-v1:1')->id, 'titre' => 'Aller-retour']);
        $export = $this->getJson('/api/v1/app/moi/export', $this->entetes)->json();

        // Le même fichier, relu par un autre membre de cette bibliothèque : des pages d'ici.
        $autre = Utilisateur::factory()->create();
        $this->entetes = ['Authorization' => 'Bearer '.$autre->createToken('t')->plainTextToken];
        $this->app['auth']->forgetGuards();

        $this->importer($export)->assertStatus(202)
            ->assertJsonPath('importes.marque_pages', 1)
            ->assertJsonPath('a_convertir', 0);
        $this->assertSame('Aller-retour', MarquePage::query()->where('utilisateur_id', $autre->id)->value('titre'));
    }
}
