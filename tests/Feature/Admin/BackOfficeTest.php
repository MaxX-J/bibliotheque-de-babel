<?php

namespace Tests\Feature\Admin;

use App\Administration\Comptes;
use App\Bibliotheque\Reglages as LesReglages;
use App\Bibliotheque\Validation;
use App\Filament\Pages\Reglages;
use App\Filament\Resources\Signalements\Pages\ListSignalements;
use App\Filament\Resources\TextesBannis\Pages\ListTextesBannis;
use App\Filament\Resources\Utilisateurs\Pages\ListUtilisateurs;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Signalement;
use App\Models\TexteBanni;
use App\Models\Utilisateur;
use App\Moderation\TextesBannis;
use Babel\Moteur\Moteur;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\Pages\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Le back-office (A1 à A11) : accès réservé aux administrateurs, et les actions de modération.
 */
class BackOfficeTest extends TestCase
{
    use RefreshDatabase;

    private Bibliotheque $ici;

    private Utilisateur $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ici = Bibliotheque::factory()->locale()->create();
        $this->admin = Utilisateur::factory()->admin()->create(['pseudo' => 'gardienne']);
    }

    private function adresse(string $ecriture): Adresse
    {
        return Adresse::enregistrer($this->ici, Validation::valider($ecriture)->adresse);
    }

    // ---------------------------------------------------------------- accès

    public function test_la_page_de_connexion_est_ouverte(): void
    {
        $this->get('/admin/login')->assertOk();
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_un_administrateur_voit_toutes_les_pages(): void
    {
        $this->actingAs($this->admin);

        foreach (['/admin', '/admin/utilisateurs', '/admin/signalements', '/admin/textes-bannis', '/admin/bibliotheques', '/admin/reglages'] as $page) {
            $this->get($page)->assertOk();
        }
    }

    public function test_se_connecter_au_back_office_note_la_derniere_connexion(): void
    {
        $admin = Utilisateur::factory()->admin()->create(['email' => 'admin@exemple.test', 'mot_de_passe_hache' => 'un-long-secret']);

        Livewire::test(Login::class)
            ->fillForm(['email' => 'admin@exemple.test', 'password' => 'un-long-secret'])
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($admin);
        $this->assertNotNull($admin->fresh()->derniere_connexion_le);
    }

    public function test_le_back_office_est_en_francais(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('Tableau de bord');
    }

    public function test_un_membre_ou_un_admin_suspendu_n_entre_pas(): void
    {
        $this->actingAs(Utilisateur::factory()->create())->get('/admin')->assertForbidden();
        $this->actingAs(Utilisateur::factory()->admin()->suspendu()->create())->get('/admin/utilisateurs')->assertForbidden();
    }

    // ---------------------------------------------------------------- comptes (A1 à A3)

    public function test_suspendre_retablir_et_promouvoir_un_compte(): void
    {
        $membre = Utilisateur::factory()->create();
        $membre->createToken('session');
        $this->actingAs($this->admin);

        Livewire::test(ListUtilisateurs::class)
            ->assertCanSeeTableRecords([$membre, $this->admin])
            ->callAction(TestAction::make('suspendre')->table($membre));

        $this->assertTrue($membre->fresh()->estSuspendu());
        $this->assertSame(0, $membre->tokens()->count());

        Livewire::test(ListUtilisateurs::class)->callAction(TestAction::make('retablir')->table($membre));
        $this->assertFalse($membre->fresh()->estSuspendu());

        Livewire::test(ListUtilisateurs::class)->callAction(TestAction::make('promouvoir')->table($membre));
        $this->assertTrue($membre->fresh()->estAdmin());
    }

    public function test_un_administrateur_ne_peut_ni_se_suspendre_ni_se_supprimer(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ListUtilisateurs::class)
            ->assertActionHidden(TestAction::make('suspendre')->table($this->admin))
            ->assertActionHidden(TestAction::make('supprimer')->table($this->admin));

        $this->expectException(\RuntimeException::class);
        app(Comptes::class)->suspendre($this->admin, $this->admin);
    }

    public function test_supprimer_un_compte_garde_ses_signalements_sans_auteur(): void
    {
        $membre = Utilisateur::factory()->create();
        $annotation = Annotation::query()->create(['utilisateur_id' => $this->admin->id, 'adresse_id' => $this->adresse('0-w1-s1-v1:1')->id, 'contenu' => 'x', 'est_publique' => true]);
        $signalement = Signalement::query()->create(['annotation_id' => $annotation->id, 'auteur_id' => $membre->id, 'motif' => 'm', 'statut' => 'en_attente']);
        $this->actingAs($this->admin);

        Livewire::test(ListUtilisateurs::class)->callAction(TestAction::make('supprimer')->table($membre));

        $this->assertModelMissing($membre);
        $this->assertNull($signalement->fresh()->auteur_id);
    }

    // ---------------------------------------------------------------- signalements (A4)

    public function test_masquer_le_contenu_traite_tous_ses_signalements_en_attente(): void
    {
        $auteur = Utilisateur::factory()->create();
        $annotation = Annotation::query()->create(['utilisateur_id' => $auteur->id, 'adresse_id' => $this->adresse('0-w1-s1-v1:1')->id, 'contenu' => 'Propos déplacés', 'est_publique' => true]);
        $premier = Signalement::query()->create(['annotation_id' => $annotation->id, 'motif' => 'Insultant', 'statut' => 'en_attente']);
        $second = Signalement::query()->create(['annotation_id' => $annotation->id, 'motif' => 'Hors sujet', 'statut' => 'en_attente']);
        $this->actingAs($this->admin);

        Livewire::test(ListSignalements::class)
            ->assertCanSeeTableRecords([$premier, $second])
            ->callAction(TestAction::make('masquer')->table($premier));

        $this->assertNotNull($annotation->fresh()->masque_le);
        foreach ([$premier, $second] as $signalement) {
            $this->assertSame('traite', $signalement->fresh()->statut);
            $this->assertSame($this->admin->id, $signalement->fresh()->traite_par_id);
        }
        $this->getJson('/api/v1/app/pages/0-w1-s1-v1:1')->assertJsonPath('annotations', []);

        Livewire::test(ListSignalements::class)
            ->set('tableFilters.statut.value', 'traite')
            ->callAction(TestAction::make('retablir')->table($premier));
        $this->assertNull($annotation->fresh()->masque_le);
    }

    public function test_rejeter_un_signalement_ne_touche_pas_au_contenu(): void
    {
        $annotation = Annotation::query()->create(['utilisateur_id' => $this->admin->id, 'adresse_id' => $this->adresse('0-w1-s1-v1:1')->id, 'contenu' => 'Rien de grave', 'est_publique' => true]);
        $signalement = Signalement::query()->create(['annotation_id' => $annotation->id, 'motif' => 'Bof', 'statut' => 'en_attente']);
        $this->actingAs($this->admin);

        Livewire::test(ListSignalements::class)->callAction(TestAction::make('rejeter')->table($signalement));

        $this->assertSame('rejete', $signalement->fresh()->statut);
        $this->assertNull($annotation->fresh()->masque_le);
    }

    // ---------------------------------------------------------------- textes bannis (A5, A7)

    public function test_declarer_un_texte_banni_marque_les_pages_publiees_qui_le_contiennent(): void
    {
        $moteur = $this->app->make(Moteur::class);
        $pageBannie = $this->adresse($moteur->chercher('texte interdit', 'exact'));
        $pagePublieeAilleurs = $this->adresse($moteur->chercher('un texte interdit ici', 'bruit'));
        $pageSaine = $this->adresse('0-w1-s1-v1:1');
        foreach ([$pagePublieeAilleurs, $pageSaine] as $page) {
            Annotation::query()->create(['utilisateur_id' => $this->admin->id, 'adresse_id' => $page->id, 'contenu' => 'x', 'est_publique' => true]);
        }
        $this->actingAs($this->admin);

        Livewire::test(ListTextesBannis::class)
            ->callAction('declarer', data: ['texte' => 'Texte INTERDIT !', 'motif' => 'Démonstration']);

        $texte = TexteBanni::query()->sole();
        $this->assertSame(['texte interdit', 'applique', $this->ici->id], [$texte->texte, $texte->statut, $texte->origine_id]);
        $this->assertSame($texte->id, $pageBannie->fresh()->texte_banni_id);
        $this->assertSame($texte->id, $pagePublieeAilleurs->fresh()->texte_banni_id);
        $this->assertNull($pageSaine->fresh()->texte_banni_id);

        // Il est publié au réseau (A6, B5).
        config(['bibliotheque.jeton_reseau' => 'jeton']);
        $this->getJson('/api/v1/textes-bannis', ['Authorization' => 'Bearer jeton'])->assertJsonPath('elements.0.texte', 'texte interdit');
    }

    public function test_lever_un_bannissement_retire_ses_marques(): void
    {
        $texte = app(TextesBannis::class)->declarer('texte interdit', null);
        $page = $this->adresse($this->app->make(Moteur::class)->chercher('texte interdit', 'exact'));
        $page->update(['texte_banni_id' => $texte->id]);
        $this->actingAs($this->admin);

        Livewire::test(ListTextesBannis::class)->callAction(TestAction::make('lever')->table($texte));

        $this->assertSame('rejete', $texte->fresh()->statut);
        $this->assertNull($page->fresh()->texte_banni_id);
    }

    public function test_appliquer_ou_rejeter_un_texte_propose_par_un_pair(): void
    {
        $voisine = Bibliotheque::factory()->create(['identifiant' => 'voisine']);
        $applique = TexteBanni::query()->create(['texte' => 'texte du voisin', 'empreinte' => hash('sha256', 'texte du voisin'), 'origine_id' => $voisine->id, 'statut' => 'propose']);
        $rejete = TexteBanni::query()->create(['texte' => 'autre texte', 'empreinte' => hash('sha256', 'autre texte'), 'origine_id' => $voisine->id, 'statut' => 'propose']);
        $this->actingAs($this->admin);

        Livewire::test(ListTextesBannis::class)
            ->callAction(TestAction::make('appliquer')->table($applique))
            ->callAction(TestAction::make('rejeter')->table($rejete));

        $this->assertSame('applique', $applique->fresh()->statut);
        $this->assertSame('rejete', $rejete->fresh()->statut);

        // Un texte venu d'ailleurs n'est jamais republié, même appliqué ici.
        config(['bibliotheque.jeton_reseau' => 'jeton']);
        $this->getJson('/api/v1/textes-bannis', ['Authorization' => 'Bearer jeton'])->assertJsonPath('elements', []);
    }

    public function test_un_texte_deja_banni_ou_vide_est_refuse(): void
    {
        $textes = app(TextesBannis::class);
        $textes->declarer('texte interdit', null);

        // Déjà banni sous une autre écriture, puis vide une fois normalisé.
        foreach (['TEXTE  interdit', '?!'] as $texte) {
            try {
                $textes->declarer($texte, null);
                $this->fail("« {$texte} » a été accepté.");
            } catch (\RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(1, TexteBanni::query()->count());
    }

    // ---------------------------------------------------------------- réglages (A8, A10)

    public function test_les_reglages(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(Reglages::class)
            ->assertSet('data.nom', 'La bibliothèque d\'ici')
            ->set('data.nom', 'La bibliothèque des sables')
            ->set('data.description', 'Toutes les pages possibles.')
            ->set('data.inscriptions_ouvertes', false)
            ->set('data.quota_par_minute', 120)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('La bibliothèque des sables', $this->ici->fresh()->nom);
        $this->assertFalse(LesReglages::inscriptionsOuvertes());
        $this->assertSame(120, LesReglages::quotaParMinute());
        $this->getJson('/api/v1/identite')->assertJsonPath('nom', 'La bibliothèque des sables')->assertJsonPath('description', 'Toutes les pages possibles.');
        $this->postJson('/api/v1/app/auth/inscription', ['pseudo' => 'x', 'email' => 'x@exemple.test', 'mot_de_passe' => 'un-long-secret'])->assertForbidden();
    }

    public function test_le_quota_ne_descend_pas_sous_60(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(Reglages::class)->set('data.quota_par_minute', 10)->call('save')->assertHasErrors(['data.quota_par_minute']);

        $this->assertSame(60, LesReglages::quotaParMinute());
    }
}
