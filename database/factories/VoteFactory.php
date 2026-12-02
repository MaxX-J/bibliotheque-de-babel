<?php

namespace Database\Factories;

use App\Models\Adresse;
use App\Models\Utilisateur;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vote>
 */
class VoteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'utilisateur_id' => Utilisateur::factory(),
            'adresse_id' => Adresse::factory(),
            'valeur' => fake()->randomElement([1, -1]),
        ];
    }
}
