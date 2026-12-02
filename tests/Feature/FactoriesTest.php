<?php

namespace Tests\Feature;

use App\Bibliotheque\Validation;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Signalement;
use App\Models\TexteBanni;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Chaque factory produit une ligne qui respecte le MLD : clés étrangères, empreintes,
 * positions sans trou.
 */
class FactoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_adresse_fabriquee_est_valide_et_ses_empreintes_correspondent(): void
    {
        $adresse = Adresse::factory()->create();
        $livre = Adresse::factory()->pour('0-w1-s1-v1')->create();

        $this->assertSame('page', Validation::valider($adresse->ecriture())->niveau());
        $this->assertSame(Adresse::empreinteDe($adresse->valeur()), $adresse->empreinte);
        $this->assertSame(Adresse::empreinteDe($adresse->valeur()->livre()), $adresse->empreinte_livre);
        $this->assertNull($livre->page);
    }

    public function test_les_factories_des_contenus_des_membres(): void
    {
        $collection = Collection::factory()->publique()->avecPages(3)->create();

        $this->assertSame([1, 2, 3], $collection->pages()->pluck('position')->all());
        $this->assertNotNull(MarquePage::factory()->create()->utilisateur_id);
        $this->assertTrue(Annotation::factory()->publique()->create()->est_publique);
        $this->assertSame(7, strlen(LienCourt::factory()->create()->slug));
        $this->assertSame('en_attente', Signalement::factory()->create()->statut);
        $this->assertContains(Vote::factory()->create()->valeur, [1, -1]);
        $this->assertSame('applique', TexteBanni::factory()->applique()->create()->statut);
    }
}
