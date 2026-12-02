<?php

namespace Tests\Feature\App;

use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\TexteBanni;
use App\Models\Utilisateur;
use Babel\Moteur\Moteur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as RequeteHttp;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\VerifieLeContrat;
use Tests\TestCase;

/**
 * Les bibliothèques du réseau dans l'application web (V13, V16, V21, A9 vue publique).
 */
class BibliothequesTest extends TestCase
{
    use RefreshDatabase;
    use VerifieLeContrat;

    private Bibliotheque $ici;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->ici = Bibliotheque::factory()->locale()->create(['description' => 'Toutes les pages.']);
        Bibliotheque::factory()->create(['identifiant' => 'voisine', 'nom' => 'La voisine', 'url_actuelle' => 'https://voisine.exemple.test', 'etat' => 'en_ligne', 'dernier_contact_le' => now()]);
    }

    private function bannir(string $texte): void
    {
        TexteBanni::query()->create(['texte' => $texte, 'empreinte' => hash('sha256', $texte), 'origine_id' => $this->ici->id, 'statut' => 'applique']);
    }

    /**
     * La voisine répond à POST /lectures ; ses pages contiennent « texte interdit » si elles finissent par :2.
     */
    private static function lecturesDeLaVoisine(): \Closure
    {
        return fn (RequeteHttp $r) => Http::response(['bibliotheque' => 'voisine', 'elements' => array_map(fn (string $a) => [
            'adresse' => $a,
            'texte' => str_pad(str_ends_with($a, ':2') ? 'un texte interdit ici' : 'rien a signaler', 3200),
            'erreurs' => null,
        ], $r['adresses'])]);
    }

    public function test_la_liste_des_bibliotheques_sans_appel_reseau(): void
    {
        config(['bibliotheque.application_web' => 'http://localhost:4200']);
        Bibliotheque::factory()->create(['identifiant' => 'eteinte', 'nom' => str_repeat('n', 150), 'etat' => 'hors_ligne', 'cle_changee_le' => now()]);

        $reponse = $this->getJson('/api/v1/app/bibliotheques')->assertOk();

        $this->assertConformeAuSchema($reponse, 'ListeBibliotheques');
        $this->assertSame(['ici', 'eteinte', 'voisine'], array_column($reponse->json('elements'), 'identifiant'));
        $reponse->assertJsonPath('elements.0.est_locale', true)
            ->assertJsonPath('elements.0.etat', 'en_ligne')
            ->assertJsonPath('elements.0.application_web', 'http://localhost:4200')
            ->assertJsonPath('elements.0.description', 'Toutes les pages.')
            ->assertJsonPath('elements.1.etat', 'hors_ligne')
            ->assertJsonPath('elements.2.application_web', null);
        $this->assertNotNull($reponse->json('elements.1.cle_changee_le'));
        Http::assertNothingSent();
    }

    public function test_une_bibliotheque_inconnue_donne_404(): void
    {
        foreach (['/collections', '/collections/1', '/pages-populaires'] as $chemin) {
            $reponse = $this->getJson("/api/v1/app/bibliotheques/inconnue{$chemin}")->assertNotFound();
            $this->assertConformeAuSchema($reponse, 'ReponseErreur');
            $reponse->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_LIBRARY');
        }
    }

    public function test_notre_identifiant_donne_nos_collections_et_nos_pages(): void
    {
        $collection = Collection::query()->create(['utilisateur_id' => Utilisateur::factory()->create()->id, 'nom' => 'Publique', 'est_publique' => true]);

        $this->assertConformeAuSchema($this->getJson('/api/v1/app/bibliotheques/ici/collections')->assertOk()->assertJsonPath('total', 1), 'ListeCollections');
        $this->assertConformeAuSchema($this->getJson("/api/v1/app/bibliotheques/ici/collections/{$collection->id}")->assertOk(), 'Collection');
        $this->assertConformeAuSchema($this->getJson('/api/v1/app/bibliotheques/ici/pages-populaires')->assertOk(), 'ListePagesPopulaires');
        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------- collections d'un pair

    public function test_les_collections_d_un_pair_sont_lues_chez_lui(): void
    {
        $liste = ['lot' => 2, 'taille' => 5, 'total' => 6, 'elements' => [['id' => 'c-12', 'nom' => 'Chez la voisine', 'description' => '', 'nombre_pages' => 3, 'maj_le' => '2026-12-01T10:00:00+00:00']]];
        Http::fake(['voisine.exemple.test/api/v1/collections*' => Http::response($liste)]);

        $reponse = $this->getJson('/api/v1/app/bibliotheques/voisine/collections?lot=2&taille=5')->assertOk();

        $this->assertConformeAuSchema($reponse, 'ListeCollections');
        $reponse->assertExactJson($liste);
        Http::assertSent(fn (RequeteHttp $r) => $r->url() === 'https://voisine.exemple.test/api/v1/collections?lot=2&taille=5');
    }

    public function test_un_lot_mal_ecrit_est_refuse_avant_tout_appel(): void
    {
        $this->getJson('/api/v1/app/bibliotheques/voisine/collections?taille=51')->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'taille');
        $this->getJson('/api/v1/app/bibliotheques/voisine/pages-populaires?taille=0')->assertUnprocessable();

        Http::assertNothingSent();
    }

    public function test_un_pair_hors_contrat_injoignable_ou_occupe(): void
    {
        Http::fake([
            'voisine.exemple.test/api/v1/collections?*' => Http::sequence()
                ->push(['lot' => 1, 'taille' => 20, 'total' => 1, 'elements' => [['id' => 12, 'nom' => 'id en nombre', 'description' => '', 'nombre_pages' => 0, 'maj_le' => '2026-12-01T10:00:00+00:00']]])
                ->pushResponse(Http::response(['erreurs' => [['code' => 'ERR_TOO_MANY_REQUESTS', 'champ' => null, 'message' => 'Plus tard.']]], 429, ['Retry-After' => '7'])),
            'voisine.exemple.test/api/v1/pages-populaires*' => fn () => throw new ConnectionException('Délai dépassé'),
        ]);

        $this->getJson('/api/v1/app/bibliotheques/voisine/collections')->assertStatus(502)->assertJsonPath('erreurs.0.code', 'ERR_PEER_UNREACHABLE');
        $this->getJson('/api/v1/app/bibliotheques/voisine/collections')->assertStatus(503)->assertHeader('Retry-After', '7');
        $this->getJson('/api/v1/app/bibliotheques/voisine/pages-populaires')->assertStatus(502);
        $this->assertSame(2, Bibliotheque::query()->where('identifiant', 'voisine')->value('echecs_consecutifs'));
    }

    public function test_une_collection_d_un_pair_sans_les_pages_qui_contiennent_nos_textes_bannis(): void
    {
        $this->bannir('texte interdit');
        $pageBannieIci = $this->app->make(Moteur::class)->chercher('texte interdit', 'bruit');
        Http::fake([
            'voisine.exemple.test/api/v1/collections/c-12' => Http::response([
                'id' => 'c-12', 'nom' => 'Mélange', 'description' => 'Des pages d\'ici et de là.', 'nombre_pages' => 4, 'maj_le' => '2026-12-01T10:00:00+00:00',
                'pages' => [
                    ['position' => 1, 'bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1'],
                    ['position' => 2, 'bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:2'],
                    ['position' => 3, 'bibliotheque' => 'ici', 'adresse' => $pageBannieIci],
                    ['position' => 4, 'bibliotheque' => 'lointaine', 'adresse' => '0-w1-s1-v1:2'],
                ],
            ]),
            'voisine.exemple.test/api/v1/lectures' => self::lecturesDeLaVoisine(),
        ]);

        $reponse = $this->getJson('/api/v1/app/bibliotheques/voisine/collections/c-12')->assertOk();

        $this->assertConformeAuSchema($reponse, 'Collection');
        $reponse->assertJsonPath('nombre_pages', 2)
            ->assertJsonPath('pages', [
                ['position' => 1, 'bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1'],
                // Une bibliothèque inconnue de nous : la page n'est pas vérifiable, elle reste.
                ['position' => 4, 'bibliotheque' => 'lointaine', 'adresse' => '0-w1-s1-v1:2'],
            ]);
        $this->assertSame(0, Bibliotheque::query()->where('identifiant', 'lointaine')->count());
    }

    public function test_sans_texte_banni_aucune_page_n_est_lue(): void
    {
        Http::fake(['voisine.exemple.test/api/v1/collections/c-12' => Http::response([
            'id' => 'c-12', 'nom' => 'Une', 'description' => '', 'nombre_pages' => 1, 'maj_le' => '2026-12-01T10:00:00+00:00',
            'pages' => [['position' => 1, 'bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:2']],
        ])]);

        $this->getJson('/api/v1/app/bibliotheques/voisine/collections/c-12')->assertOk()->assertJsonPath('nombre_pages', 1);

        Http::assertSentCount(1);
    }

    public function test_une_collection_inconnue_chez_le_pair_donne_404(): void
    {
        Http::fake(['voisine.exemple.test/api/v1/collections/*' => Http::response(['erreurs' => [['code' => 'ERR_NOT_FOUND', 'champ' => 'id', 'message' => 'Introuvable.']]], 404)]);

        $reponse = $this->getJson('/api/v1/app/bibliotheques/voisine/collections/99')->assertNotFound();

        $this->assertConformeAuSchema($reponse, 'ReponseErreur');
        $reponse->assertJsonPath('erreurs.0.code', 'ERR_NOT_FOUND');
        $this->assertSame(0, Bibliotheque::query()->where('identifiant', 'voisine')->value('echecs_consecutifs'));
        $this->getJson('/api/v1/app/bibliotheques/voisine/collections/..%2Fidentite')->assertNotFound();
        Http::assertSentCount(1);
    }

    // ---------------------------------------------------------------- pages populaires d'un pair

    public function test_les_pages_populaires_d_un_pair_filtrees(): void
    {
        $this->bannir('texte interdit');
        Http::fake([
            'voisine.exemple.test/api/v1/pages-populaires*' => Http::response(['elements' => [
                ['bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:2', 'score' => 9],
                ['bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1', 'score' => 4],
            ]]),
            'voisine.exemple.test/api/v1/lectures' => self::lecturesDeLaVoisine(),
        ]);

        $reponse = $this->getJson('/api/v1/app/bibliotheques/voisine/pages-populaires?taille=2')->assertOk();

        $this->assertConformeAuSchema($reponse, 'ListePagesPopulaires');
        $reponse->assertExactJson(['elements' => [['bibliotheque' => 'voisine', 'adresse' => '0-w1-s1-v1:1', 'score' => 4]]]);
        Http::assertSent(fn (RequeteHttp $r) => $r->url() === 'https://voisine.exemple.test/api/v1/pages-populaires?taille=2');
    }
}
