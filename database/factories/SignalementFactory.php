<?php

namespace Database\Factories;

use App\Models\Annotation;
use App\Models\Signalement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Un signalement en attente, par un visiteur, d'une annotation publique.
 *
 * @extends Factory<Signalement>
 */
class SignalementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'annotation_id' => Annotation::factory()->publique(),
            'auteur_id' => null,
            'motif' => fake()->sentence(),
            'statut' => 'en_attente',
        ];
    }
}
