<?php

namespace Tests\Feature\App;

use App\Bibliotheque\Validation;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\LienCourt;
use App\Models\Signalement;
use App\Models\TexteBanni;
use App\Models\Utilisateur;
use Babel\Moteur\Moteur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as RequeteHttp;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\VerifieLeContrat;
use Tests\TestCase;

/**
 * Les liens courts (V11, V12, règle 11).
 */
class LiensCourtsTest extends TestCase
{
    use RefreshDatabase;
    use VerifieLeContrat;

    private const PAGE = 'babel-w2-s3-v17:204';

    private Bibliotheque $ici;

    private Utilisateur $moi;

    /** @var array<string, string> */
    private array $entetes;

    private Moteur $moteur;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->ici = Bibliotheque::factory()->locale()->create();
        Bibliotheque::factory()->create(['identifiant' => 'voisine', 'url_actuelle' => 'https://voisine.exemple.test']);
        $this->moi = Utilisateur::factory()->create();
        $this->entetes = ['Authorization' => 'Bearer '.$this->moi->createToken('test')->plainTextToken];
        $this->moteur = $this->app->make(Moteur::class);
    }

    private function creer(array $corps, array $entetes = []): TestResponse
    {
        // Le client de test garde le membre d'une requête à l'autre : sans en-tête, on repart en visiteur.
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/v1/app/liens-courts', $corps, $entetes);
    }

    private function versPage(string $adresse = self::PAGE, array $autres = []): array
    {
        return ['cible' => ['type' => 'adresse', 'adresse' => $adresse]] + $autres;
    }

    private function bannir(string $texte = 'texte interdit'): void
    {
        TexteBanni::query()->create(['texte' => $texte, 'empreinte' => hash('sha256', $texte), 'origine_id' => $this->ici->id, 'statut' => 'applique']);
    }

    // ---------------------------------------------------------------- création

    public function test_un_visiteur_cree_un_lien_vers_une_page_avec_un_passage(): void
    {
        // Un extrait repris tel quel, espaces comprises : TrimStrings ne doit pas y toucher.
        $passage = ' '.substr($this->moteur->lire(self::PAGE), 100, 40).' ';
        $passage = str_contains($this->moteur->lire(self::PAGE), $passage) ? $passage : substr($this->moteur->lire(self::PAGE), 100, 40);

        $reponse = $this->creer($this->versPage(self::PAGE, ['passage' => $passage]))->assertCreated();

        $this->assertConformeAuSchema($reponse, 'LienCourt');
        $reponse->assertJsonPath('cible', ['type' => 'adresse', 'bibliotheque' => 'ici', 'adresse' => self::PAGE, 'niveau' => 'page'])
            ->assertJsonPath('passage', $passage)
            ->assertJsonPath('visites', 0);
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), strtotime($reponse->json('expire_le')), 5);
        $this->assertNull(LienCourt::query()->sole()->utilisateur_id);
    }

    public function test_ouvrir_un_lien_compte_une_visite(): void
    {
        $slug = $this->creer($this->versPage())->json('slug');

        $reponse = $this->getJson("/api/v1/app/liens-courts/{$slug}")->assertOk();

        $this->assertConformeAuSchema($reponse, 'LienCourtOuvert');
        $reponse->assertJsonPath('cible.adresse_a_ouvrir', self::PAGE)->assertJsonPath('passage', null);
        $this->getJson("/api/v1/app/liens-courts/{$slug}")->assertOk();
        $this->assertSame(2, LienCourt::query()->sole()->visites);
    }

    public function test_un_lien_vers_un_livre_ouvre_sa_page_1(): void
    {
        $slug = $this->creer($this->versPage('babel-w2-s3-v17'))->assertCreated()->assertJsonPath('cible.niveau', 'livre')->json('slug');

        $reponse = $this->getJson("/api/v1/app/liens-courts/{$slug}")->assertOk();

        $this->assertConformeAuSchema($reponse, 'LienCourtOuvert');
        $reponse->assertJsonPath('cible.adresse', 'babel-w2-s3-v17')->assertJsonPath('cible.adresse_a_ouvrir', 'babel-w2-s3-v17:1');
    }

    public function test_un_membre_peut_creer_un_lien_sans_expiration(): void
    {
        $reponse = $this->creer($this->versPage(self::PAGE, ['expire_le' => null]), $this->entetes)->assertCreated();

        $this->assertConformeAuSchema($reponse, 'LienCourt');
        $reponse->assertJsonPath('expire_le', null);
        $this->creer($this->versPage(), $this->entetes)->assertJsonPath('expire_le', null);
        $this->creer($this->versPage(self::PAGE, ['expire_le' => now()->addYear()->toIso8601String()]), $this->entetes)->assertCreated();
    }

    public function test_un_visiteur_ne_depasse_pas_la_duree_maximale(): void
    {
        $this->creer($this->versPage(self::PAGE, ['expire_le' => null]))->assertCreated()->assertJsonMissingPath('expire_le.0');
        $this->assertNotNull(LienCourt::query()->sole()->expire_le);
        $this->creer($this->versPage(self::PAGE, ['expire_le' => now()->addDays(10)->toIso8601String()]))->assertCreated();

        foreach ([now()->addDays(31)->toIso8601String(), now()->subDay()->toIso8601String(), '2026-13-45', 'demain'] as $date) {
            $reponse = $this->creer($this->versPage(self::PAGE, ['expire_le' => $date]))->assertUnprocessable();
            $this->assertConformeAuSchema($reponse, 'ReponseErreur');
            $reponse->assertJsonPath('erreurs.0.champ', 'expire_le');
        }
    }

    public function test_les_passages_refuses(): void
    {
        $this->creer($this->versPage(self::PAGE, ['passage' => 'ce texte n est pas dans la page'.str_repeat('x', 20)]))
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.0.champ', 'passage');
        $this->creer($this->versPage(self::PAGE, ['passage' => '']))->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'passage');
        $this->creer($this->versPage('babel-w2-s3-v17', ['passage' => 'a']))->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'passage');

        $collection = Collection::query()->create(['utilisateur_id' => $this->moi->id, 'nom' => 'Publique', 'est_publique' => true]);
        $this->creer(['cible' => ['type' => 'collection', 'id' => (string) $collection->id], 'passage' => 'a'])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.0.champ', 'passage');

        $this->assertSame(0, LienCourt::query()->count());
    }

    public function test_les_cibles_refusees(): void
    {
        $this->creer([])->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'cible');
        $this->creer(['cible' => ['type' => 'page', 'adresse' => self::PAGE]])->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'cible.type');
        $this->creer(['cible' => ['type' => 'adresse']])->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'cible.adresse');
        $this->creer($this->versPage('0-w1-s1-v33:1'))->assertNotFound()->assertJsonPath('erreurs.0.code', 'ERR_OUT_OF_BOUNDS');
        $this->creer($this->versPage('ABC-w1-s1-v1'))->assertUnprocessable()->assertJsonPath('erreurs.0.code', 'ERR_INVALID_HEX_CHARS');
        $this->creer(['cible' => ['type' => 'adresse', 'adresse' => self::PAGE, 'bibliotheque' => 'inconnue']])
            ->assertNotFound()
            ->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_LIBRARY');

        $this->assertSame(0, LienCourt::query()->count());
    }

    // ---------------------------------------------------------------- collections

    public function test_un_lien_vers_une_collection_publique_la_renvoie_entiere(): void
    {
        $this->bannir();
        $collection = Collection::query()->create(['utilisateur_id' => $this->moi->id, 'nom' => 'Publique', 'est_publique' => true]);
        $bannie = Adresse::enregistrer($this->ici, Validation::valider($this->moteur->chercher('texte interdit', 'bruit'))->adresse);
        $bannie->update(['texte_banni_id' => TexteBanni::query()->value('id')]);
        CollectionPage::query()->insert([
            ['collection_id' => $collection->id, 'position' => 1, 'adresse_id' => $bannie->id],
            ['collection_id' => $collection->id, 'position' => 2, 'adresse_id' => Adresse::enregistrer($this->ici, Validation::valider(self::PAGE)->adresse)->id],
        ]);

        $creation = $this->creer(['cible' => ['type' => 'collection', 'id' => (string) $collection->id]])->assertCreated();
        $this->assertConformeAuSchema($creation, 'LienCourt');
        $creation->assertJsonPath('cible', ['type' => 'collection', 'id' => (string) $collection->id]);

        $reponse = $this->getJson('/api/v1/app/liens-courts/'.$creation->json('slug'))->assertOk();

        $this->assertConformeAuSchema($reponse, 'LienCourtOuvert');
        $reponse->assertJsonPath('cible.type', 'collection')
            ->assertJsonPath('cible.collection.nombre_pages', 1)
            ->assertJsonPath('cible.collection.pages', [['position' => 2, 'bibliotheque' => 'ici', 'adresse' => self::PAGE]]);
    }

    public function test_seul_son_auteur_cree_un_lien_vers_une_collection_privee(): void
    {
        $privee = Collection::query()->create(['utilisateur_id' => $this->moi->id, 'nom' => 'Privée']);
        $cible = ['cible' => ['type' => 'collection', 'id' => (string) $privee->id]];

        $this->creer($cible)->assertNotFound()->assertJsonPath('erreurs.0.champ', 'id');
        $this->creer(['cible' => ['type' => 'collection', 'id' => '9999']])->assertNotFound();
        $slug = $this->creer($cible, $this->entetes)->assertCreated()->json('slug');

        // Tant qu'elle est privée, le lien ne s'ouvre pas.
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/app/liens-courts/{$slug}")->assertNotFound();
        $privee->update(['est_publique' => true]);
        $this->getJson("/api/v1/app/liens-courts/{$slug}")->assertOk();
        $privee->update(['masque_le' => now()]);
        $this->getJson("/api/v1/app/liens-courts/{$slug}")->assertNotFound();
    }

    // ---------------------------------------------------------------- ouverture

    public function test_un_lien_inconnu_masque_ou_expire(): void
    {
        $slug = $this->creer($this->versPage())->json('slug');
        // Un slug fixe avec minuscules et majuscules : un slug tiré au hasard peut n'avoir
        // aucune minuscule, et rester le même une fois en majuscules.
        LienCourt::query()->where('slug', $slug)->update(['slug' => $slug = 'AbCdEfG']);

        $this->getJson('/api/v1/app/liens-courts/inconnu')->assertNotFound()->assertJsonPath('erreurs.0.champ', 'slug');
        $this->getJson('/api/v1/app/liens-courts/ABCDEFG')->assertNotFound();
        $this->getJson('/api/v1/app/liens-courts/AbCdEfG')->assertOk();

        $this->travel(31)->days();
        $reponse = $this->getJson("/api/v1/app/liens-courts/{$slug}")->assertStatus(410);
        $this->assertConformeAuSchema($reponse, 'ReponseErreur');
        $reponse->assertJsonPath('erreurs.0.code', 'ERR_SHORT_LINK_EXPIRED')->assertJsonPath('erreurs.0.champ', 'slug');

        LienCourt::query()->update(['masque_le' => now()]);
        $this->getJson("/api/v1/app/liens-courts/{$slug}")->assertNotFound();
    }

    public function test_un_lien_vers_une_page_bannie_est_cree_mais_ne_s_ouvre_pas(): void
    {
        $this->bannir();
        $bannie = $this->moteur->chercher('texte interdit', 'bruit');

        $slug = $this->creer($this->versPage($bannie))->assertCreated()->json('slug');

        $this->getJson("/api/v1/app/liens-courts/{$slug}")->assertNotFound();
    }

    public function test_les_410_pages_d_un_livre_sont_verifiees(): void
    {
        $this->bannir();
        $livre = preg_replace('/:\d+\z/', '', $this->moteur->chercher('texte interdit', 'bruit'));

        $slug = $this->creer($this->versPage($livre))->assertCreated()->json('slug');

        $this->assertNotNull(Adresse::query()->whereNull('page')->sole()->texte_banni_id);
        $this->getJson("/api/v1/app/liens-courts/{$slug}")->assertNotFound();
    }

    public function test_un_livre_d_ailleurs_est_lu_par_lots_de_50(): void
    {
        $this->bannir();
        Http::fake(['voisine.exemple.test/api/v1/lectures' => function (RequeteHttp $requete) {
            return Http::response([
                'bibliotheque' => 'voisine',
                'elements' => array_map(fn (string $adresse) => [
                    'adresse' => $adresse,
                    'texte' => str_pad(str_ends_with($adresse, ':300') ? 'ici un texte interdit' : 'rien', 3200),
                    'erreurs' => null,
                ], $requete['adresses']),
            ]);
        }]);

        $slug = $this->creer(['cible' => ['type' => 'adresse', 'adresse' => 'babel-w2-s3-v17', 'bibliotheque' => 'voisine']])
            ->assertCreated()
            ->json('slug');

        Http::assertSentCount(9);
        $this->getJson("/api/v1/app/liens-courts/{$slug}")->assertNotFound();
    }

    public function test_un_pair_injoignable_n_empeche_pas_de_creer_le_lien(): void
    {
        $this->bannir();
        Http::fake(['voisine.exemple.test/*' => fn () => throw new ConnectionException('Délai dépassé')]);

        $slug = $this->creer(['cible' => ['type' => 'adresse', 'adresse' => self::PAGE, 'bibliotheque' => 'voisine']])->assertCreated()->json('slug');

        $this->getJson("/api/v1/app/liens-courts/{$slug}")->assertOk()->assertJsonPath('cible.bibliotheque', 'voisine');
    }

    // ---------------------------------------------------------------- mes liens

    public function test_mes_liens_courts(): void
    {
        $premier = $this->creer($this->versPage(), $this->entetes)->json('slug');
        $this->travel(1)->minutes();
        $second = $this->creer($this->versPage('babel-w2-s3-v17'), $this->entetes)->json('slug');
        $this->creer($this->versPage());
        $this->getJson("/api/v1/app/liens-courts/{$premier}");

        $reponse = $this->getJson('/api/v1/app/moi/liens-courts', $this->entetes)->assertOk();

        $this->assertConformeAuSchema($reponse, 'ListeLiensCourts');
        $this->assertSame([$second, $premier], array_column($reponse->json('elements'), 'slug'));
        $reponse->assertJsonPath('total', 2)->assertJsonPath('elements.1.visites', 1);
    }

    public function test_supprimer_un_de_mes_liens_emporte_ses_signalements(): void
    {
        $mien = $this->creer($this->versPage(), $this->entetes)->json('slug');
        $dUnVisiteur = $this->creer($this->versPage())->json('slug');
        Signalement::query()->create(['lien_court_id' => LienCourt::query()->where('slug', $mien)->value('id'), 'motif' => 'Test', 'statut' => 'en_attente']);

        $this->deleteJson("/api/v1/app/moi/liens-courts/{$dUnVisiteur}", [], $this->entetes)->assertNotFound();
        $this->deleteJson("/api/v1/app/moi/liens-courts/{$mien}", [], $this->entetes)->assertNoContent();

        $this->assertSame([$dUnVisiteur], LienCourt::query()->pluck('slug')->all());
        $this->assertSame(0, Signalement::query()->count());
    }
}
