<?php

namespace Tests\Feature\App;

use App\Bibliotheque\Validation;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Signalement;
use App\Models\TexteBanni;
use App\Models\Utilisateur;
use Babel\Moteur\Moteur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\VerifieLeContrat;
use Tests\TestCase;

/**
 * Les annotations du membre (M6, V14, règle 9).
 */
class AnnotationsTest extends TestCase
{
    use RefreshDatabase;
    use VerifieLeContrat;

    private const PAGE = 'babel-w2-s3-v17:204';

    private Bibliotheque $ici;

    private Utilisateur $moi;

    /** @var array<string, string> */
    private array $entetes;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->ici = Bibliotheque::factory()->locale()->create();
        Bibliotheque::factory()->create(['identifiant' => 'voisine']);
        $this->moi = Utilisateur::factory()->create(['pseudo' => 'lectrice']);
        $this->entetes = ['Authorization' => 'Bearer '.$this->moi->createToken('test')->plainTextToken];
    }

    private function annoter(array $donnees): TestResponse
    {
        return $this->postJson('/api/v1/app/moi/annotations', $donnees + ['adresse' => self::PAGE, 'contenu' => 'Une belle page.', 'est_publique' => false], $this->entetes);
    }

    public function test_annoter_une_page(): void
    {
        $reponse = $this->annoter(['contenu' => 'Le tout début.', 'est_publique' => true])->assertCreated();

        $this->assertConformeAuSchema($reponse, 'Annotation');
        $reponse->assertJsonPath('bibliotheque', 'ici')
            ->assertJsonPath('adresse', self::PAGE)
            ->assertJsonPath('contenu', 'Le tout début.')
            ->assertJsonPath('est_publique', true)
            ->assertJsonPath('masquee', false)
            ->assertJsonPath('auteur', ['pseudo' => 'lectrice'])
            ->assertJsonPath('est_a_moi', true);

        // Un visiteur la voit sur la page.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/app/pages/'.self::PAGE)->assertJsonPath('annotations.0.id', $reponse->json('id'));
    }

    public function test_une_annotation_privee_n_est_vue_que_par_son_auteur(): void
    {
        $id = $this->annoter(['est_publique' => false])->assertCreated()->json('id');

        $this->getJson('/api/v1/app/pages/'.self::PAGE, $this->entetes)->assertJsonPath('annotations.0.id', $id);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/app/pages/'.self::PAGE)->assertJsonPath('annotations', []);
    }

    public function test_annoter_une_page_d_ailleurs_sans_appel_reseau_quand_elle_est_privee(): void
    {
        $this->annoter(['bibliotheque' => 'voisine'])->assertCreated()->assertJsonPath('bibliotheque', 'voisine');

        Http::assertNothingSent();
    }

    public function test_les_annotations_refusees(): void
    {
        foreach ([
            [['contenu' => ''], 'contenu'],
            [['contenu' => str_repeat('é', 2001)], 'contenu'],
            [['est_publique' => 'oui'], 'est_publique'],
            [['est_publique' => 1], 'est_publique'],
            [['adresse' => 12], 'adresse'],
        ] as [$corps, $champ]) {
            $reponse = $this->annoter($corps)->assertUnprocessable();
            $this->assertConformeAuSchema($reponse, 'ReponseErreur');
            $reponse->assertJsonPath('erreurs.0.code', 'ERR_INVALID_PARAMETER')->assertJsonPath('erreurs.0.champ', $champ);
        }

        $this->postJson('/api/v1/app/moi/annotations', ['adresse' => self::PAGE], $this->entetes)
            ->assertUnprocessable()
            ->assertJsonCount(2, 'erreurs');
        $this->annoter(['adresse' => 'babel-w2-s3-v17'])->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'page');
        $this->annoter(['adresse' => '0-w1-s1-v33:1'])->assertNotFound()->assertJsonPath('erreurs.0.code', 'ERR_OUT_OF_BOUNDS');
        $this->annoter(['bibliotheque' => 'inconnue'])->assertNotFound()->assertJsonPath('erreurs.0.code', 'ERR_UNKNOWN_LIBRARY');
        $this->assertSame(0, Annotation::query()->count());
    }

    public function test_2000_caracteres_accentues_sont_acceptes(): void
    {
        $this->annoter(['contenu' => str_repeat('é', 2000)])->assertCreated();
    }

    public function test_lister_mes_annotations_de_la_plus_recente(): void
    {
        $premiere = $this->annoter(['contenu' => 'Première', 'est_publique' => true])->json('id');
        $this->travel(1)->minutes();
        $seconde = $this->annoter(['contenu' => 'Seconde', 'bibliotheque' => 'voisine'])->json('id');
        Annotation::query()->create(['utilisateur_id' => Utilisateur::factory()->create()->id, 'adresse_id' => Annotation::query()->first()->adresse_id, 'contenu' => 'Pas à moi', 'est_publique' => true]);

        $reponse = $this->getJson('/api/v1/app/moi/annotations', $this->entetes)->assertOk();

        $this->assertConformeAuSchema($reponse, 'ListeAnnotations');
        $this->assertSame([$seconde, $premiere], array_column($reponse->json('elements'), 'id'));
        $reponse->assertJsonPath('total', 2)->assertJsonPath('elements.0.bibliotheque', 'voisine');
        $this->getJson('/api/v1/app/moi/annotations?taille=1&lot=2', $this->entetes)->assertJsonPath('elements.0.id', $premiere);
    }

    public function test_modifier_une_annotation(): void
    {
        $id = $this->annoter([])->json('id');

        $reponse = $this->patchJson("/api/v1/app/moi/annotations/{$id}", ['contenu' => 'Corrigée'], $this->entetes)->assertOk();
        $this->assertConformeAuSchema($reponse, 'Annotation');
        $reponse->assertJsonPath('contenu', 'Corrigée')->assertJsonPath('est_publique', false);

        $this->patchJson("/api/v1/app/moi/annotations/{$id}", ['est_publique' => true], $this->entetes)
            ->assertOk()
            ->assertJsonPath('est_publique', true)
            ->assertJsonPath('contenu', 'Corrigée');

        $this->patchJson("/api/v1/app/moi/annotations/{$id}", [], $this->entetes)->assertUnprocessable();
        $this->patchJson("/api/v1/app/moi/annotations/{$id}", ['contenu' => ''], $this->entetes)->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'contenu');
        $this->patchJson("/api/v1/app/moi/annotations/{$id}", ['est_publique' => 'non'], $this->entetes)->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'est_publique');
    }

    public function test_supprimer_une_annotation_emporte_ses_signalements(): void
    {
        $id = $this->annoter(['est_publique' => true])->json('id');
        Signalement::query()->create(['annotation_id' => $id, 'motif' => 'Hors sujet', 'statut' => 'en_attente']);

        $this->deleteJson("/api/v1/app/moi/annotations/{$id}", [], $this->entetes)->assertNoContent();

        $this->assertSame(0, Annotation::query()->count());
        $this->assertSame(0, Signalement::query()->count());
        $this->deleteJson("/api/v1/app/moi/annotations/{$id}", [], $this->entetes)->assertNotFound();
    }

    public function test_l_annotation_d_un_autre_repond_404(): void
    {
        $autre = Utilisateur::factory()->create();
        $sienne = Annotation::query()->create([
            'utilisateur_id' => $autre->id,
            'adresse_id' => Adresse::enregistrer($this->ici, Validation::valider(self::PAGE)->adresse)->id,
            'contenu' => 'À un autre',
            'est_publique' => true,
        ]);

        foreach ([(string) $sienne->id, '9999', 'abc'] as $id) {
            $reponse = $this->patchJson("/api/v1/app/moi/annotations/{$id}", ['contenu' => 'Volée'], $this->entetes)->assertNotFound();
            $this->assertConformeAuSchema($reponse, 'ReponseErreur');
            $this->deleteJson("/api/v1/app/moi/annotations/{$id}", [], $this->entetes)->assertNotFound();
        }

        $this->assertSame('À un autre', $sienne->fresh()->contenu);
    }

    public function test_une_annotation_publique_sur_une_page_bannie_est_masquee_aux_autres(): void
    {
        TexteBanni::query()->create(['texte' => 'texte interdit', 'empreinte' => hash('sha256', 'texte interdit'), 'origine_id' => $this->ici->id, 'statut' => 'applique']);
        $bannie = $this->app->make(Moteur::class)->chercher('texte interdit', 'bruit');

        $reponse = $this->annoter(['adresse' => $bannie, 'est_publique' => true])->assertCreated();

        $reponse->assertJsonPath('masquee', true);
        $this->getJson('/api/v1/app/pages/'.$bannie, $this->entetes)->assertJsonCount(1, 'annotations');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/app/pages/'.$bannie)->assertJsonPath('annotations', []);
    }

    public function test_rendre_publique_une_annotation_verifie_sa_page(): void
    {
        TexteBanni::query()->create(['texte' => 'texte interdit', 'empreinte' => hash('sha256', 'texte interdit'), 'origine_id' => $this->ici->id, 'statut' => 'applique']);
        $bannie = $this->app->make(Moteur::class)->chercher('texte interdit', 'bruit');
        $id = $this->annoter(['adresse' => $bannie, 'est_publique' => false])->assertJsonPath('masquee', false)->json('id');

        $this->patchJson("/api/v1/app/moi/annotations/{$id}", ['est_publique' => true], $this->entetes)->assertJsonPath('masquee', true);
    }

    public function test_les_annotations_exigent_d_etre_connecte(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/app/moi/annotations')->assertUnauthorized();
        $this->postJson('/api/v1/app/moi/annotations', ['adresse' => self::PAGE, 'contenu' => 'x', 'est_publique' => true])->assertUnauthorized();
    }
}
