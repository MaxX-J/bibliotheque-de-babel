<?php

namespace Tests\Feature\App;

use App\Events\RechercheReseauTerminee;
use App\Events\ResultatRechercheReseau;
use App\Models\Bibliotheque;
use App\Models\Recherche;
use App\Models\Utilisateur;
use Babel\Moteur\Moteur;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as RequeteHttp;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\VerifieLeContrat;
use Tests\TestCase;

/**
 * La recherche sur tout le réseau (V15). En test, la file est synchrone : les tâches des
 * pairs tournent pendant la requête, et la recherche est déjà terminée à la réponse.
 */
class RechercheReseauTest extends TestCase
{
    use RefreshDatabase;
    use VerifieLeContrat;

    private const ID = '3f2c8a1e-6b7d-4c1a-9e2f-0a1b2c3d4e5f';

    private const TEXTE = 'ou est passe l ete';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Bibliotheque::factory()->locale()->create();
        foreach (['voisine', 'lente', 'occupee'] as $pair) {
            Bibliotheque::factory()->create(['identifiant' => $pair, 'url_actuelle' => "https://{$pair}.exemple.test", 'etat' => 'en_ligne']);
        }
        Bibliotheque::factory()->create(['identifiant' => 'eteinte', 'url_actuelle' => 'https://eteinte.exemple.test', 'etat' => 'hors_ligne']);

        Http::fake([
            'voisine.exemple.test/api/v1/recherches' => fn (RequeteHttp $r) => Http::response([
                'bibliotheque' => 'voisine', 'texte_normalise' => $r['texte'], 'mode' => $r['mode'], 'adresse' => 'babel-w2-s3-v17:204',
            ]),
            'lente.exemple.test/*' => fn () => throw new ConnectionException('Délai dépassé'),
            'occupee.exemple.test/*' => Http::response(['erreurs' => [['code' => 'ERR_TOO_MANY_REQUESTS', 'champ' => null, 'message' => 'Plus tard.']]], 429, ['Retry-After' => '5']),
        ]);
    }

    private function lancer(array $corps = [], array $entetes = []): TestResponse
    {
        return $this->postJson('/api/v1/app/recherches-reseau', $corps + ['identifiant' => self::ID, 'texte' => 'Où est passé l\'été ?', 'mode' => 'exact'], $entetes);
    }

    private function assertEvenementConforme(array $charge, string $schema): void
    {
        $this->assertConformeAuSchema(TestResponse::fromBaseResponse(new JsonResponse($charge)), $schema);
    }

    public function test_lancer_une_recherche_sur_le_reseau(): void
    {
        $reponse = $this->lancer()->assertStatus(202);

        $this->assertConformeAuSchema($reponse, 'RechercheReseauLancee');
        $reponse->assertExactJson([
            'identifiant' => self::ID,
            'texte_normalise' => self::TEXTE,
            'mode' => 'exact',
            'locale' => ['bibliotheque' => 'ici', 'adresse' => $this->app->make(Moteur::class)->chercher(self::TEXTE, 'exact')],
            'interroges' => ['lente', 'occupee', 'voisine'],
            'absents' => ['eteinte'],
            'delai_pair_ms' => 2000,
            'canal' => 'recherche-reseau.'.self::ID,
        ]);

        // Le texte part normalisé chez les pairs ; un pair hors ligne n'est pas interrogé.
        Http::assertSent(fn (RequeteHttp $r) => $r->url() === 'https://voisine.exemple.test/api/v1/recherches' && $r['texte'] === self::TEXTE && $r['mode'] === 'exact');
        Http::assertNotSent(fn (RequeteHttp $r) => str_contains($r->url(), 'eteinte'));
    }

    public function test_l_etat_donne_les_resultats_dans_l_ordre_d_arrivee(): void
    {
        $this->lancer()->assertStatus(202);

        $reponse = $this->getJson('/api/v1/app/recherches-reseau/'.self::ID)->assertOk();

        $this->assertConformeAuSchema($reponse, 'EtatRechercheReseau');
        $reponse->assertJsonPath('etat', 'terminee')->assertJsonPath('absents', ['eteinte']);
        $resultats = $reponse->json('resultats');
        $this->assertSame(['lente', 'occupee', 'voisine'], array_column($resultats, 'bibliotheque'));
        $this->assertSame(['sans_reponse', 'occupe', 'trouve'], array_column($resultats, 'statut'));
        $this->assertSame([null, null, 'babel-w2-s3-v17:204'], array_column($resultats, 'adresse'));
        $this->assertSame(self::TEXTE, $resultats[2]['texte_normalise']);
    }

    public function test_un_echec_compte_mais_pas_un_429(): void
    {
        $this->lancer()->assertStatus(202);

        $this->assertSame(1, Bibliotheque::query()->where('identifiant', 'lente')->value('echecs_consecutifs'));
        $this->assertSame(0, Bibliotheque::query()->where('identifiant', 'occupee')->value('echecs_consecutifs'));
        $this->assertNotNull(Bibliotheque::query()->where('identifiant', 'voisine')->value('dernier_contact_le'));
    }

    public function test_les_evenements_temps_reel(): void
    {
        Event::fake([ResultatRechercheReseau::class, RechercheReseauTerminee::class]);

        $this->lancer()->assertStatus(202);

        Event::assertDispatchedTimes(ResultatRechercheReseau::class, 3);
        Event::assertDispatched(ResultatRechercheReseau::class, function (ResultatRechercheReseau $e) {
            $this->assertSame('recherche-reseau.'.self::ID, $e->broadcastOn()->name);
            $this->assertSame('resultat', $e->broadcastAs());
            $this->assertEvenementConforme($e->broadcastWith(), 'EvenementResultat');

            return true;
        });
        Event::assertDispatched(RechercheReseauTerminee::class, function (RechercheReseauTerminee $e) {
            $this->assertSame('terminee', $e->broadcastAs());
            $this->assertEvenementConforme($e->broadcastWith(), 'EvenementTerminee');
            $this->assertSame(['interroges' => 3, 'ont_repondu' => 1], ['interroges' => $e->interroges, 'ont_repondu' => $e->ontRepondu]);
            $this->assertSame(['lente', 'occupee', 'eteinte'], $e->absents);

            return true;
        });
    }

    public function test_avec_le_cache_en_base_la_recherche_se_termine(): void
    {
        // Le cache de production (CACHE_STORE=database) : increment() renvoie false sur une
        // clé absente, contrairement au cache array des autres tests.
        config(['cache.default' => 'database']);

        $this->lancer()->assertStatus(202);

        $this->getJson('/api/v1/app/recherches-reseau/'.self::ID)
            ->assertOk()
            ->assertJsonPath('etat', 'terminee')
            ->assertJsonCount(3, 'resultats');
    }

    public function test_reverb_eteint_n_empeche_pas_la_recherche_de_se_terminer(): void
    {
        // Ce que fait le diffuseur Reverb quand le serveur WebSocket ne répond pas.
        $reverbEteint = fn () => throw new BroadcastException('Reverb ne répond pas');
        Event::listen(ResultatRechercheReseau::class, $reverbEteint);
        Event::listen(RechercheReseauTerminee::class, $reverbEteint);

        $this->lancer()->assertStatus(202);

        $this->getJson('/api/v1/app/recherches-reseau/'.self::ID)
            ->assertOk()
            ->assertJsonPath('etat', 'terminee')
            ->assertJsonCount(3, 'resultats');
    }

    public function test_une_reponse_hors_contrat_est_sans_reponse(): void
    {
        Bibliotheque::factory()->create(['identifiant' => 'bizarre', 'url_actuelle' => 'https://bizarre.exemple.test', 'etat' => 'en_ligne']);
        Http::fake(['bizarre.exemple.test/*' => Http::response(['bibliotheque' => 'autre', 'texte_normalise' => self::TEXTE, 'mode' => 'exact', 'adresse' => 'babel-w2-s3-v17:204'])]);

        $this->lancer()->assertStatus(202);

        $resultats = collect($this->getJson('/api/v1/app/recherches-reseau/'.self::ID)->json('resultats'))->keyBy('bibliotheque');
        $this->assertSame('sans_reponse', $resultats['bizarre']['statut']);
        $this->assertSame(1, Bibliotheque::query()->where('identifiant', 'bizarre')->value('echecs_consecutifs'));
    }

    public function test_sans_pair_en_ligne_la_recherche_est_terminee_tout_de_suite(): void
    {
        Bibliotheque::query()->where('est_locale', false)->update(['etat' => 'hors_ligne']);
        Event::fake([RechercheReseauTerminee::class]);

        $this->lancer()->assertStatus(202)->assertJsonPath('interroges', []);

        Event::assertDispatched(RechercheReseauTerminee::class, fn (RechercheReseauTerminee $e) => $e->interroges === 0 && $e->ontRepondu === 0);
        $this->getJson('/api/v1/app/recherches-reseau/'.self::ID)->assertJsonPath('etat', 'terminee')->assertJsonPath('resultats', []);
        Http::assertNothingSent();
    }

    public function test_un_membre_garde_la_recherche_dans_son_historique(): void
    {
        $membre = Utilisateur::factory()->create();

        $this->lancer([], ['Authorization' => 'Bearer '.$membre->createToken('t')->plainTextToken])->assertStatus(202);

        $this->assertSame('reseau', Recherche::query()->sole()->portee);
    }

    public function test_les_recherches_refusees(): void
    {
        $this->lancer()->assertStatus(202);

        $reponse = $this->lancer()->assertConflict();
        $this->assertConformeAuSchema($reponse, 'ReponseErreur');
        $reponse->assertJsonPath('erreurs.0.champ', 'identifiant');

        foreach (['3F2C8A1E-6B7D-4C1A-9E2F-0A1B2C3D4E5F', '3f2c8a1e-6b7d-1c1a-9e2f-0a1b2c3d4e5f', 'pas-un-uuid'] as $identifiant) {
            $this->lancer(['identifiant' => $identifiant])->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'identifiant');
        }
        $this->postJson('/api/v1/app/recherches-reseau', ['texte' => 'abc', 'mode' => 'exact'])->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'identifiant');
        $this->lancer(['identifiant' => '9d1e2a3b-4c5d-4e6f-8a7b-1c2d3e4f5a6b', 'texte' => '?!'])->assertUnprocessable()->assertJsonPath('erreurs.0.code', 'ERR_EMPTY_QUERY');
    }

    public function test_une_recherche_inconnue_donne_404(): void
    {
        $reponse = $this->getJson('/api/v1/app/recherches-reseau/'.self::ID)->assertNotFound();

        $this->assertConformeAuSchema($reponse, 'ReponseErreur');
    }
}
