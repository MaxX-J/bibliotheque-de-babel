<?php

namespace Tests\Feature\Reseau;

use App\Models\Bibliotheque;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as RequeteHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * L'annonce à l'annuaire et la mise à jour des pairs (documentation-annuaire.md).
 */
class AnnuaireTest extends TestCase
{
    use RefreshDatabase;

    private const ANNUAIRE = 'https://annuaire.exemple.test/babel';

    private Bibliotheque $ici;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'app.url' => 'https://ici.ngrok-free.app/',
            'bibliotheque.annuaire.url' => self::ANNUAIRE,
            'bibliotheque.annuaire.secret' => 'babel_secret_de_test',
        ]);
        $this->ici = Bibliotheque::factory()->locale()->create(['url_actuelle' => 'https://ancienne.ngrok-free.app']);
    }

    /**
     * @param  list<array<string, mixed>>  $pairs
     */
    private function annuaireRepond(array $pairs, array $avertissements = []): void
    {
        Http::fake([self::ANNUAIRE.'/api/v1/*' => Http::response([
            'bibliotheque' => ['identifiant' => 'ici', 'nom' => 'Ici', 'url' => 'https://ici.ngrok-free.app', 'empreinte_cle' => str_repeat('a', 64), 'contrat' => '1.1.0', 'en_ligne' => true, 'derniere_annonce_le' => '2026-12-02T09:00:00Z'],
            'pairs' => $pairs,
            'annonce_suivante_s' => 300,
            'avertissements' => $avertissements,
        ])]);
    }

    private static function pair(string $identifiant, array $autres = []): array
    {
        return $autres + [
            'identifiant' => $identifiant,
            'nom' => 'Bibliothèque '.$identifiant,
            'url' => "https://{$identifiant}.ngrok-free.app",
            'empreinte_cle' => hash('sha256', $identifiant),
            'contrat' => '1.1.0',
            'en_ligne' => true,
            'derniere_annonce_le' => '2026-12-02T09:13:12Z',
        ];
    }

    public function test_l_annonce_envoie_notre_url_publique_avec_le_secret(): void
    {
        $this->annuaireRepond([]);

        $this->artisan('bibliotheque:annoncer')->assertSuccessful();

        Http::assertSent(fn (RequeteHttp $requete) => $requete->method() === 'POST'
            && $requete->url() === self::ANNUAIRE.'/api/v1/annonce'
            && $requete->hasHeader('Authorization', 'Bearer babel_secret_de_test')
            && $requete->data() === ['url' => 'https://ici.ngrok-free.app']);
        $this->assertSame('https://ici.ngrok-free.app', $this->ici->fresh()->url_actuelle);
        $this->assertNotNull($this->ici->fresh()->vue_annuaire_le);
    }

    public function test_les_pairs_sont_ranges_dans_les_bibliotheques(): void
    {
        $this->annuaireRepond([
            self::pair('babel-nord'),
            self::pair('babel-sud', ['en_ligne' => false]),
            self::pair('ici'),
            ['identifiant' => 'PAS VALIDE', 'url' => 'https://x.test'],
            self::pair('sans-url', ['url' => 'javascript:alert(1)']),
            'nimporte quoi',
        ]);

        $this->artisan('bibliotheque:annoncer')->assertSuccessful();

        $nord = Bibliotheque::query()->where('identifiant', 'babel-nord')->sole();
        $this->assertSame('Bibliothèque babel-nord', $nord->nom);
        $this->assertSame('https://babel-nord.ngrok-free.app', $nord->url_actuelle);
        $this->assertSame(hash('sha256', 'babel-nord'), $nord->empreinte_cle);
        $this->assertSame('en_ligne', $nord->etat);
        $this->assertFalse($nord->est_locale);
        $this->assertSame('hors_ligne', Bibliotheque::query()->where('identifiant', 'babel-sud')->value('etat'));
        $this->assertSame(['babel-nord', 'babel-sud', 'ici'], Bibliotheque::query()->orderBy('identifiant')->pluck('identifiant')->all());
        $this->assertTrue($this->ici->fresh()->est_locale);
    }

    public function test_une_nouvelle_url_et_un_changement_de_cle_sont_suivis(): void
    {
        $nord = Bibliotheque::factory()->create(['identifiant' => 'babel-nord', 'url_actuelle' => 'https://vieille.ngrok-free.app', 'empreinte_cle' => hash('sha256', 'ancienne cle')]);
        $this->annuaireRepond([self::pair('babel-nord')]);

        $this->artisan('bibliotheque:annoncer')->assertSuccessful();

        $nord->refresh();
        $this->assertSame('https://babel-nord.ngrok-free.app', $nord->url_actuelle);
        $this->assertSame(hash('sha256', 'babel-nord'), $nord->empreinte_cle);
        $this->assertNotNull($nord->cle_changee_le);
        $this->assertSame(1, Bibliotheque::query()->where('identifiant', 'babel-nord')->count());
    }

    public function test_un_pair_en_echec_chez_nous_reste_hors_ligne(): void
    {
        Bibliotheque::factory()->create(['identifiant' => 'babel-nord', 'etat' => 'hors_ligne', 'echecs_consecutifs' => 3]);
        $this->annuaireRepond([self::pair('babel-nord')]);

        $this->artisan('bibliotheque:annoncer')->assertSuccessful();

        $this->assertSame('hors_ligne', Bibliotheque::query()->where('identifiant', 'babel-nord')->value('etat'));
    }

    public function test_les_avertissements_de_l_annuaire_sont_affiches(): void
    {
        $this->annuaireRepond([], ['description doit être une chaîne']);

        $this->artisan('bibliotheque:annoncer')
            ->expectsOutputToContain('description doit être une chaîne')
            ->assertSuccessful();
    }

    public function test_un_refus_de_l_annuaire_fait_echouer_la_commande(): void
    {
        Http::fake([self::ANNUAIRE.'/*' => Http::response(['erreurs' => [['code' => 'ERR_INVALID_ANNOUNCE_SECRET', 'champ' => null, 'message' => 'Secret faux.']]], 401)]);

        $this->artisan('bibliotheque:annoncer')
            ->expectsOutputToContain('ERR_INVALID_ANNOUNCE_SECRET')
            ->assertFailed();
    }

    public function test_sans_secret_on_ne_contacte_pas_l_annuaire(): void
    {
        config(['bibliotheque.annuaire.secret' => null]);

        $this->artisan('bibliotheque:annoncer')->expectsOutputToContain('BABEL_SECRET_ANNONCE')->assertFailed();

        Http::assertNothingSent();
    }

    public function test_relire_les_pairs_sans_s_annoncer(): void
    {
        $this->annuaireRepond([self::pair('babel-nord')]);

        $this->artisan('bibliotheque:annoncer --pairs')->assertSuccessful();

        Http::assertSent(fn (RequeteHttp $requete) => $requete->method() === 'GET' && $requete->url() === self::ANNUAIRE.'/api/v1/pairs');
        $this->assertSame('https://ancienne.ngrok-free.app', $this->ici->fresh()->url_actuelle);
        $this->assertSame(1, Bibliotheque::query()->where('identifiant', 'babel-nord')->count());
    }

    public function test_l_annonce_est_planifiee_toutes_les_5_minutes(): void
    {
        $evenements = collect($this->app->make(Schedule::class)->events())
            ->filter(fn ($evenement) => str_contains($evenement->command ?? '', 'bibliotheque:annoncer'));

        $this->assertCount(1, $evenements);
        $this->assertSame('*/5 * * * *', $evenements->first()->expression);
    }
}
