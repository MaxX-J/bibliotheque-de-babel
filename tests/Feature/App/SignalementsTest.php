<?php

namespace Tests\Feature\App;

use App\Bibliotheque\Validation;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\VerifieLeContrat;
use Tests\TestCase;

/**
 * Signaler un contenu publié (V17, V18).
 */
class SignalementsTest extends TestCase
{
    use RefreshDatabase;
    use VerifieLeContrat;

    private Utilisateur $moi;

    /** @var array<string, string> */
    private array $entetes;

    private Annotation $publique;

    protected function setUp(): void
    {
        parent::setUp();

        $ici = Bibliotheque::factory()->locale()->create();
        $this->moi = Utilisateur::factory()->create();
        $this->entetes = ['Authorization' => 'Bearer '.$this->moi->createToken('test')->plainTextToken];
        $auteur = Utilisateur::factory()->create();
        $this->publique = Annotation::query()->create([
            'utilisateur_id' => $auteur->id,
            'adresse_id' => Adresse::enregistrer($ici, Validation::valider('0-w1-s1-v1:1')->adresse)->id,
            'contenu' => 'Propos déplacés',
            'est_publique' => true,
        ]);
    }

    private function signaler(string $type, string $id, array $entetes = [], string $motif = 'Propos insultants.'): TestResponse
    {
        return $this->postJson('/api/v1/app/signalements', ['cible' => ['type' => $type, 'id' => $id], 'motif' => $motif], $entetes);
    }

    public function test_un_visiteur_signale_une_annotation_publique(): void
    {
        $reponse = $this->signaler('annotation', (string) $this->publique->id)->assertCreated();

        $this->assertConformeAuSchema($reponse, 'Signalement');
        $reponse->assertJsonPath('cible', ['type' => 'annotation', 'id' => (string) $this->publique->id])
            ->assertJsonPath('motif', 'Propos insultants.')
            ->assertJsonPath('statut', 'en_attente');
        $this->assertNull(Signalement::query()->sole()->auteur_id);

        // Un visiteur n'a pas de compte : chaque signalement est nouveau.
        $this->signaler('annotation', (string) $this->publique->id)->assertCreated();
        $this->assertSame(2, Signalement::query()->count());
    }

    public function test_un_membre_qui_signale_deux_fois_recoit_son_signalement(): void
    {
        $premier = $this->signaler('annotation', (string) $this->publique->id, $this->entetes)->assertCreated()->json('id');

        $reponse = $this->signaler('annotation', (string) $this->publique->id, $this->entetes, 'Autre motif.')->assertOk();

        $this->assertConformeAuSchema($reponse, 'Signalement');
        $reponse->assertJsonPath('id', $premier)->assertJsonPath('motif', 'Propos insultants.');
        $this->assertSame(1, Signalement::query()->count());
    }

    public function test_signaler_une_collection_publique_et_un_lien_court(): void
    {
        $collection = Collection::query()->create(['utilisateur_id' => $this->moi->id, 'nom' => 'Publique', 'est_publique' => true]);
        LienCourt::query()->create(['slug' => 'Ab3dE6f', 'adresse_id' => $this->publique->adresse_id, 'expire_le' => now()->addDay()]);

        $this->signaler('collection', (string) $collection->id)->assertCreated()->assertJsonPath('cible.type', 'collection');
        $reponse = $this->signaler('lien_court', 'Ab3dE6f')->assertCreated();

        $this->assertConformeAuSchema($reponse, 'Signalement');
        $reponse->assertJsonPath('cible', ['type' => 'lien_court', 'id' => 'Ab3dE6f']);
    }

    public function test_on_ne_signale_que_ce_qui_est_publie(): void
    {
        $privee = Annotation::query()->create(['utilisateur_id' => $this->moi->id, 'adresse_id' => $this->publique->adresse_id, 'contenu' => 'Privée', 'est_publique' => false]);
        $masquee = Annotation::query()->create(['utilisateur_id' => $this->moi->id, 'adresse_id' => $this->publique->adresse_id, 'contenu' => 'Masquée', 'est_publique' => true, 'masque_le' => now()]);
        $collectionPrivee = Collection::query()->create(['utilisateur_id' => $this->moi->id, 'nom' => 'Privée']);

        foreach ([
            ['annotation', (string) $privee->id],
            ['annotation', (string) $masquee->id],
            ['annotation', '9999'],
            ['annotation', 'abc'],
            ['collection', (string) $collectionPrivee->id],
            ['lien_court', 'inconnu'],
        ] as [$type, $id]) {
            $reponse = $this->signaler($type, $id)->assertNotFound();
            $this->assertConformeAuSchema($reponse, 'ReponseErreur');
            $reponse->assertJsonPath('erreurs.0.code', 'ERR_NOT_FOUND');
        }

        $this->assertSame(0, Signalement::query()->count());
    }

    public function test_les_signalements_refuses(): void
    {
        $id = (string) $this->publique->id;

        $this->postJson('/api/v1/app/signalements', ['cible' => ['type' => 'annotation', 'id' => $id]])->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'motif');
        $this->signaler('annotation', $id, motif: '')->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'motif');
        $this->signaler('annotation', $id, motif: str_repeat('m', 501))->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'motif');
        $this->signaler('page', '0-w1-s1-v1:1')->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'cible.type');
        $this->postJson('/api/v1/app/signalements', ['motif' => 'x'])->assertUnprocessable()->assertJsonPath('erreurs.0.champ', 'cible');
    }

    public function test_mes_signalements(): void
    {
        $collection = Collection::query()->create(['utilisateur_id' => $this->moi->id, 'nom' => 'Publique', 'est_publique' => true]);
        $premier = $this->signaler('annotation', (string) $this->publique->id, $this->entetes)->json('id');
        $this->travel(1)->minutes();
        $second = $this->signaler('collection', (string) $collection->id, $this->entetes)->json('id');
        $this->app['auth']->forgetGuards();
        $this->signaler('collection', (string) $collection->id);

        $reponse = $this->getJson('/api/v1/app/moi/signalements', $this->entetes)->assertOk();

        $this->assertConformeAuSchema($reponse, 'ListeSignalements');
        $this->assertSame([$second, $premier], array_column($reponse->json('elements'), 'id'));
        $reponse->assertJsonPath('total', 2);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/app/moi/signalements')->assertUnauthorized();
    }
}
