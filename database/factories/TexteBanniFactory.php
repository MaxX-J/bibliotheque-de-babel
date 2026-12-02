<?php

namespace Database\Factories;

use App\Bibliotheque\Normalisation;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Un texte banni normalisé (F3), relevé chez une autre bibliothèque et en attente de
 * décision ; applique() le rend appliqué tout de suite, comme une déclaration locale.
 *
 * @extends Factory<TexteBanni>
 */
class TexteBanniFactory extends Factory
{
    public function definition(): array
    {
        $texte = Normalisation::normaliser(fake()->words(4, true));

        return [
            'texte' => $texte,
            'empreinte' => hash('sha256', $texte),
            'motif' => null,
            'origine_id' => Bibliotheque::factory(),
            'statut' => 'propose',
        ];
    }

    public function applique(): static
    {
        return $this->state(['statut' => 'applique', 'decide_le' => now()]);
    }
}
