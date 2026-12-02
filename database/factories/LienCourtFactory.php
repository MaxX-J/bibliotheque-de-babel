<?php

namespace Database\Factories;

use App\Models\Adresse;
use App\Models\LienCourt;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Un lien court de visiteur vers une page, qui expire dans 30 jours.
 *
 * @extends Factory<LienCourt>
 */
class LienCourtFactory extends Factory
{
    public function definition(): array
    {
        return [
            'slug' => Str::random(7),
            'utilisateur_id' => null,
            'adresse_id' => Adresse::factory(),
            'collection_id' => null,
            'passage' => null,
            'visites' => 0,
            'expire_le' => now()->addDays(30),
        ];
    }
}
