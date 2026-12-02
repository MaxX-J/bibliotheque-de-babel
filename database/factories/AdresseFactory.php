<?php

namespace Database\Factories;

use App\Bibliotheque\Adresse as AdresseValide;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Une adresse enregistrée, toujours valide (F5), avec ses deux empreintes calculées.
 *
 * @extends Factory<Adresse>
 */
class AdresseFactory extends Factory
{
    public function definition(): array
    {
        return self::colonnes(new AdresseValide(
            fake()->regexify('[1-9a-z][0-9a-z]{0,7}'),
            fake()->numberBetween(1, 4),
            fake()->numberBetween(1, 5),
            fake()->numberBetween(1, 32),
            fake()->numberBetween(1, 410),
        )) + ['bibliotheque_id' => Bibliotheque::factory()];
    }

    /**
     * Une adresse précise, par exemple '0-w1-s1-v1:2'.
     */
    public function pour(string $ecriture): static
    {
        preg_match('/\A([0-9a-z]+)-w(\d)-s(\d)-v(\d+)(?::(\d+))?\z/', $ecriture, $m);

        return $this->state(fn () => self::colonnes(new AdresseValide($m[1], (int) $m[2], (int) $m[3], (int) $m[4], isset($m[5]) ? (int) $m[5] : null)));
    }

    /**
     * Un livre entier : pas de page.
     */
    public function livre(): static
    {
        return $this->state(fn (array $attributs) => self::colonnes(new AdresseValide($attributs['hexagone'], $attributs['mur'], $attributs['etagere'], $attributs['volume'], null)));
    }

    /**
     * @return array<string, mixed>
     */
    private static function colonnes(AdresseValide $adresse): array
    {
        return [
            'hexagone' => $adresse->hexagone,
            'mur' => $adresse->mur,
            'etagere' => $adresse->etagere,
            'volume' => $adresse->volume,
            'page' => $adresse->page,
            'empreinte' => Adresse::empreinteDe($adresse),
            'empreinte_livre' => Adresse::empreinteDe($adresse->livre()),
        ];
    }
}
