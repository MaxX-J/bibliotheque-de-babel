<?php

namespace Database\Factories;

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Annotation>
 */
class AnnotationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'utilisateur_id' => Utilisateur::factory(),
            'adresse_id' => Adresse::factory(),
            'contenu' => fake()->sentence(),
            'est_publique' => false,
        ];
    }

    public function publique(): static
    {
        return $this->state(['est_publique' => true]);
    }
}
