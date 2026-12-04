<?php

namespace Tests\Feature\Reseau;

use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Laravel Reverb : la route d'autorisation des canaux privés passe sous /api avec Sanctum,
 * pour le front Angular qui s'authentifie par jeton (pas de session).
 */
class DiffusionTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_route_d_autorisation_refuse_un_visiteur(): void
    {
        $this->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-App.Models.Utilisateur.1'])
            ->assertUnauthorized();
    }

    public function test_la_route_d_autorisation_accepte_un_jeton(): void
    {
        $utilisateur = Utilisateur::factory()->create();
        $jeton = $utilisateur->createToken('test')->plainTextToken;

        $this->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-App.Models.Utilisateur.{$utilisateur->id}"], ['Authorization' => "Bearer {$jeton}"])
            ->assertSuccessful();
    }

    public function test_seul_le_proprietaire_ecoute_son_canal_prive(): void
    {
        [$moi, $autre] = Utilisateur::factory()->count(2)->create();

        $autoriser = fn (Utilisateur $qui, int $id) => app('Illuminate\Contracts\Broadcasting\Broadcaster')
            ->getChannels()->get('App.Models.Utilisateur.{id}')($qui, (string) $id);

        $this->assertTrue($autoriser($moi, $moi->id));
        $this->assertFalse($autoriser($autre, $moi->id));
    }
}
