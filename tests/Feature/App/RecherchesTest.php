<?php

namespace Tests\Feature\App;

use App\Models\ActiviteJour;
use App\Models\Bibliotheque;
use App\Models\Recherche;
use App\Models\Utilisateur;
use Babel\Moteur\Moteur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\VerifieLeContrat;
use Tests\TestCase;

/**
 * La recherche locale de l'application (V4, V5, V6) et l'historique du membre (M8).
 */
class RecherchesTest extends TestCase
{
    use RefreshDatabase;
    use VerifieLeContrat;

    private Utilisateur $moi;

    /** @var array<string, string> */
    private array $entetes;

    protected function setUp(): void
    {
        parent::setUp();

        Bibliotheque::factory()->locale()->create();
        $this->moi = Utilisateur::factory()->create();
        $this->entetes = ['Authorization' => 'Bearer '.$this->moi->createToken('test')->plainTextToken];
    }

    private function chercher(array $corps, array $entetes = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/v1/app/recherches', $corps, $entetes);
    }

    public function test_un_visiteur_cherche_sans_laisser_d_historique(): void
    {
        $reponse = $this->chercher(['texte' => 'Où est passé l\'été ?', 'mode' => 'exact'])->assertOk();

        $this->assertConformeAuSchema($reponse, 'ResultatRecherche');
        $reponse->assertJsonPath('bibliotheque', 'ici')
            ->assertJsonPath('texte_normalise', 'ou est passe l ete')
            ->assertJsonPath('adresse', $this->app->make(Moteur::class)->chercher('ou est passe l ete', 'exact'));
        $this->assertSame(0, Recherche::query()->count());
        $this->assertSame(1, ActiviteJour::query()->sole()->recherches);
    }

    public function test_un_membre_garde_ses_recherches(): void
    {
        $this->chercher(['texte' => 'La Bibliothèque', 'mode' => 'bruit'], $this->entetes)->assertOk();

        $recherche = Recherche::query()->sole();
        $this->assertSame([$this->moi->id, 'la bibliotheque', 'bruit', 'locale'], [$recherche->utilisateur_id, $recherche->texte, $recherche->mode, $recherche->portee]);
    }

    public function test_le_mode_page_n_entre_pas_dans_l_historique(): void
    {
        $page = $this->app->make(Moteur::class)->lire('0-w1-s1-v1:1');

        $this->chercher(['texte' => $page, 'mode' => 'page'], $this->entetes)->assertOk()->assertJsonPath('adresse', '0-w1-s1-v1:1');

        $this->assertSame(0, Recherche::query()->count());
    }

    public function test_une_recherche_refusee(): void
    {
        $reponse = $this->chercher(['texte' => '?!', 'mode' => 'exact'])->assertUnprocessable();

        $this->assertConformeAuSchema($reponse, 'ReponseErreur');
        $reponse->assertJsonPath('erreurs.0.code', 'ERR_EMPTY_QUERY');
        $this->chercher(['texte' => 'abc', 'mode' => 'Exact'])->assertUnprocessable()->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_MODE');
        $this->assertSame(0, ActiviteJour::query()->count());
    }

    public function test_mon_historique_de_la_plus_recente(): void
    {
        $this->chercher(['texte' => 'premiere', 'mode' => 'exact'], $this->entetes);
        $this->travel(1)->minutes();
        $this->chercher(['texte' => 'seconde', 'mode' => 'bruit'], $this->entetes);
        Recherche::query()->create(['utilisateur_id' => Utilisateur::factory()->create()->id, 'texte' => 'pas a moi', 'mode' => 'exact', 'portee' => 'locale']);

        $this->app['auth']->forgetGuards();
        $reponse = $this->getJson('/api/v1/app/moi/recherches', $this->entetes)->assertOk();

        $this->assertConformeAuSchema($reponse, 'ListeRecherches');
        $this->assertSame(['seconde', 'premiere'], array_column($reponse->json('elements'), 'texte'));
        $reponse->assertJsonPath('total', 2)->assertJsonPath('elements.0.portee', 'locale');
    }

    public function test_effacer_une_recherche_ou_tout_l_historique(): void
    {
        $this->chercher(['texte' => 'premiere', 'mode' => 'exact'], $this->entetes);
        $this->chercher(['texte' => 'seconde', 'mode' => 'exact'], $this->entetes);
        $autre = Recherche::query()->create(['utilisateur_id' => Utilisateur::factory()->create()->id, 'texte' => 'pas a moi', 'mode' => 'exact', 'portee' => 'locale']);
        $premiere = Recherche::query()->where('texte', 'premiere')->value('id');

        $this->app['auth']->forgetGuards();
        $this->deleteJson("/api/v1/app/moi/recherches/{$premiere}", [], $this->entetes)->assertNoContent();
        $reponse = $this->deleteJson("/api/v1/app/moi/recherches/{$autre->id}", [], $this->entetes)->assertNotFound();
        $this->assertConformeAuSchema($reponse, 'ReponseErreur');
        $this->deleteJson('/api/v1/app/moi/recherches/abc', [], $this->entetes)->assertNotFound();
        $this->assertSame(['seconde', 'pas a moi'], Recherche::query()->orderBy('id')->pluck('texte')->all());

        $this->deleteJson('/api/v1/app/moi/recherches', [], $this->entetes)->assertNoContent();
        $this->assertSame(['pas a moi'], Recherche::query()->pluck('texte')->all());
    }

    public function test_l_historique_exige_d_etre_connecte(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/app/moi/recherches')->assertUnauthorized();
        $this->deleteJson('/api/v1/app/moi/recherches')->assertUnauthorized();
    }
}
