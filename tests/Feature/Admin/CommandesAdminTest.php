<?php

namespace Tests\Feature\Admin;

use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Les commandes d'administration : le premier administrateur, le relevé des textes bannis (B5).
 */
class CommandesAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Bibliotheque::factory()->locale()->create();
    }

    public function test_creer_le_premier_administrateur(): void
    {
        $this->artisan('bibliotheque:admin', ['email' => 'Gardienne@Exemple.test', '--pseudo' => 'gardienne'])
            ->expectsQuestion('Mot de passe (8 caractères au moins)', 'un-long-secret')
            ->expectsQuestion('Le même, encore une fois', 'un-long-secret')
            ->assertSuccessful();

        $admin = Utilisateur::query()->sole();
        $this->assertSame(['gardienne', 'gardienne@exemple.test', 'admin'], [$admin->pseudo, $admin->email, $admin->role]);
        $this->assertTrue(Hash::check('un-long-secret', $admin->mot_de_passe_hache));
    }

    public function test_des_mots_de_passe_differents_sont_refuses(): void
    {
        $this->artisan('bibliotheque:admin', ['email' => 'gardienne@exemple.test'])
            ->expectsQuestion('Mot de passe (8 caractères au moins)', 'un-long-secret')
            ->expectsQuestion('Le même, encore une fois', 'autre-secret')
            ->assertFailed();

        $this->assertSame(0, Utilisateur::query()->count());
    }

    public function test_promouvoir_un_compte_existant(): void
    {
        $membre = Utilisateur::factory()->suspendu()->create(['email' => 'membre@exemple.test']);

        $this->artisan('bibliotheque:admin', ['email' => 'membre@exemple.test'])->assertSuccessful();

        $this->assertTrue($membre->fresh()->estAdmin());
        $this->assertFalse($membre->fresh()->estSuspendu());
    }

    public function test_relever_les_textes_bannis_des_pairs(): void
    {
        config(['bibliotheque.jeton_reseau' => 'jeton-du-reseau']);
        $voisine = Bibliotheque::factory()->create(['identifiant' => 'voisine', 'url_actuelle' => 'https://voisine.exemple.test', 'etat' => 'en_ligne']);
        Bibliotheque::factory()->create(['identifiant' => 'bizarre', 'url_actuelle' => 'https://bizarre.exemple.test', 'etat' => 'en_ligne']);
        Bibliotheque::factory()->create(['identifiant' => 'eteinte', 'url_actuelle' => 'https://eteinte.exemple.test', 'etat' => 'hors_ligne']);
        TexteBanni::query()->create(['texte' => 'deja connu', 'empreinte' => hash('sha256', 'deja connu'), 'origine_id' => Bibliotheque::locale()->id, 'statut' => 'applique']);
        Http::fake([
            'voisine.exemple.test/api/v1/textes-bannis' => Http::response(['elements' => [
                ['texte' => 'texte du voisin', 'empreinte' => hash('sha256', 'texte du voisin'), 'motif' => 'Injurieux.', 'banni_le' => '2026-12-01T10:00:00+00:00'],
                ['texte' => 'deja connu', 'empreinte' => hash('sha256', 'deja connu'), 'motif' => null, 'banni_le' => '2026-12-01T10:00:00+00:00'],
            ]]),
            'bizarre.exemple.test/*' => Http::response(['elements' => [['texte' => 'Pas Normalisé !']]]),
        ]);

        $this->artisan('bibliotheque:relever-textes-bannis')->expectsOutputToContain('1 texte(s)')->assertSuccessful();

        $propose = TexteBanni::query()->where('statut', 'propose')->sole();
        $this->assertSame(['texte du voisin', $voisine->id, 'Injurieux.'], [$propose->texte, $propose->origine_id, $propose->motif]);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'voisine') && $r->hasHeader('Authorization', 'Bearer jeton-du-reseau'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'eteinte'));
        $this->assertSame(1, Bibliotheque::query()->where('identifiant', 'bizarre')->value('echecs_consecutifs'));
    }

    public function test_sans_jeton_reseau_pas_de_releve(): void
    {
        config(['bibliotheque.jeton_reseau' => null]);

        $this->artisan('bibliotheque:relever-textes-bannis')->assertFailed();

        Http::assertNothingSent();
    }
}
