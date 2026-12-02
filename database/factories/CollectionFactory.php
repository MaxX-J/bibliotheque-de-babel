<?php

namespace Database\Factories;

use App\Models\Adresse;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Une collection privée et vide ; publique() et avecPages() la complètent.
 *
 * @extends Factory<Collection>
 */
class CollectionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'utilisateur_id' => Utilisateur::factory(),
            'nom' => ucfirst(fake()->words(3, true)),
            'description' => fake()->optional()->sentence(),
            'est_publique' => false,
        ];
    }

    public function publique(): static
    {
        return $this->state(['est_publique' => true]);
    }

    /**
     * Des pages aux positions 1 à $nombre, sans trou (règle 8).
     */
    public function avecPages(int $nombre = 3): static
    {
        return $this->afterCreating(function (Collection $collection) use ($nombre) {
            foreach (range(1, $nombre) as $position) {
                CollectionPage::query()->create([
                    'collection_id' => $collection->id,
                    'position' => $position,
                    'adresse_id' => Adresse::factory()->create()->id,
                ]);
            }
        });
    }
}
