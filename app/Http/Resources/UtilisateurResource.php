<?php

namespace App\Http\Resources;

use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Le membre tel que le décrit le contrat (schéma Utilisateur). Jamais le mot de passe.
 *
 * @mixin Utilisateur
 */
class UtilisateurResource extends JsonResource
{
    /**
     * @return array{id: string, pseudo: string, email: string, role: string, cree_le: string}
     */
    public function toArray(Request $request): array
    {
        // Jamais le hash du mot de passe ni la date de suspension : la Resource liste
        // exactement ce qui sort.
        return [
            'id' => (string) $this->id,
            'pseudo' => $this->pseudo,
            'email' => $this->email,
            'role' => $this->role,
            'cree_le' => $this->cree_le->toIso8601String(),
        ];
    }
}
