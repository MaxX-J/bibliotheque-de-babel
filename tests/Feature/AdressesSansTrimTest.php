<?php

namespace Tests\Feature;

use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\Utilisateur;
use Babel\Moteur\Moteur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\VerifieLeContrat;
use Tests\TestCase;

/**
 * Règle 7 du contrat : une adresse ne se corrige pas, pas de trim(). Une adresse envoyée
 * dans le corps avec une espace de bord doit être refusée, jamais lue ni enregistrée.
 * (Échec R10 du testeur de conformité, passage n° 12.)
 */
class AdressesSansTrimTest extends TestCase
{
    use RefreshDatabase;
    use VerifieLeContrat;

    /** @var array<string, string> */
    private array $entetes;

    protected function setUp(): void
    {
        parent::setUp();

        Bibliotheque::factory()->locale()->create();
        $this->entetes = ['Authorization' => 'Bearer '.Utilisateur::factory()->create()->createToken('test')->plainTextToken];
    }

    public function test_lectures_renvoie_l_adresse_telle_quelle_et_la_refuse(): void
    {
        $reponse = $this->postJson('/api/v1/lectures', ['adresses' => ['0-w1-s1-v1:1', ' 0-w1-s1-v1:1', '0-w1-s1-v1:1 ']])->assertOk();

        $this->assertConformeAuSchema($reponse, 'ResultatLectures');
        $reponse->assertJsonPath('elements.0.texte', $this->app->make(Moteur::class)->lire('0-w1-s1-v1:1'))
            ->assertJsonPath('elements.1.adresse', ' 0-w1-s1-v1:1')
            ->assertJsonPath('elements.1.texte', null)
            ->assertJsonPath('elements.1.erreurs.0.code', 'ERR_INVALID_HEX_CHARS')
            ->assertJsonPath('elements.1.erreurs.0.champ', 'hexagone')
            ->assertJsonPath('elements.2.adresse', '0-w1-s1-v1:1 ')
            ->assertJsonPath('elements.2.texte', null)
            ->assertJsonPath('elements.2.erreurs.0.code', 'ERR_INVALID_ADDRESS_SYNTAX');
    }

    public function test_un_marque_page_avec_une_espace_est_refuse(): void
    {
        $this->postJson('/api/v1/app/moi/marque-pages', ['adresse' => ' 0-w1-s1-v1:1'], $this->entetes)
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_HEX_CHARS');
    }

    public function test_un_lien_court_avec_une_espace_est_refuse(): void
    {
        $this->postJson('/api/v1/app/liens-courts', ['cible' => ['type' => 'adresse', 'adresse' => '0-w1-s1-v1:1 ']])
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.0.code', 'ERR_INVALID_ADDRESS_SYNTAX');
    }

    public function test_une_page_de_collection_avec_une_espace_est_refusee(): void
    {
        $collection = Collection::query()->create(['utilisateur_id' => Utilisateur::query()->value('id'), 'nom' => 'Test']);

        $this->postJson("/api/v1/app/moi/collections/{$collection->id}/pages", ['adresse' => ' 0-w1-s1-v1:1'], $this->entetes)
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.0.champ', 'hexagone');
        $this->putJson("/api/v1/app/moi/collections/{$collection->id}/pages", ['pages' => [['adresse' => '0-w1-s1-v1:1 ']]], $this->entetes)
            ->assertUnprocessable()
            ->assertJsonPath('erreurs.0.champ', 'pages.0.page');
    }
}
