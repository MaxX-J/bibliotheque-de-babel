<?php

namespace App\Models;

use App\Http\Resources\UtilisateurResource;
use Database\Factories\UtilisateurFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\HasApiTokens;

/**
 * Un compte, local à cette bibliothèque (V19, M1, M9, M10).
 */
// Attributs PHP de Laravel 13 (équivalents de $fillable et $hidden) :
// - Fillable : les seules colonnes remplissables par create()/update() avec un tableau.
//   Protège de l'affectation de masse (un client qui enverrait suspendu_le, par exemple).
// - Hidden : jamais dans toArray()/toJson(), même par erreur.
#[Fillable(['pseudo', 'email', 'mot_de_passe_hache', 'role'])]
#[Hidden(['mot_de_passe_hache', 'remember_token'])]
// Authenticatable : le modèle User de Laravel (connexion, mot de passe).
// FilamentUser et HasName : ce que Filament demande pour le back-office.
class Utilisateur extends Authenticatable implements FilamentUser, HasName
{
    /** @use HasFactory<UtilisateurFactory> */
    // HasApiTokens (Sanctum) : ajoute createToken(), tokens(), currentAccessToken().
    // HasFactory : Utilisateur::factory() dans les tests et les seeders.
    use HasApiTokens, HasFactory;

    // Nos colonnes de date sont en français : on dit à Eloquent leurs noms.
    // UPDATED_AT = null : pas de colonne de mise à jour pour cette table.
    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = null;

    // Sans cela, Eloquent chercherait la table « utilisateurs » de toute façon (pluriel
    // anglais + s), mais on l'écrit pour être explicite.
    protected $table = 'utilisateurs';

    // La colonne du mot de passe ne s'appelle pas « password » : on l'indique à Laravel.
    protected $authPasswordName = 'mot_de_passe_hache';

    // Les casts convertissent les colonnes à la lecture et à l'écriture :
    // - hashed : la valeur est hachée (bcrypt) avant d'être enregistrée ;
    // - datetime : la colonne devient un objet date Carbon (->isPast(), ->toIso8601String()…).
    protected function casts(): array
    {
        return [
            'mot_de_passe_hache' => 'hashed',
            'suspendu_le' => 'datetime',
            'derniere_connexion_le' => 'datetime',
        ];
    }

    /**
     * Ouvre une session : un jeton d'API Sanctum, à envoyer dans Authorization: Bearer.
     *
     * @return array{jeton: string, type: string, utilisateur: array<string, string>}
     */
    public function ouvrirUneSession(): array
    {
        // forceFill : remplit même une colonne absente de Fillable (c'est le serveur qui écrit).
        $this->forceFill(['derniere_connexion_le' => now()])->save();

        return [
            // createToken enregistre le HASH du jeton en base (personal_access_tokens) et renvoie
            // le jeton en clair UNE seule fois : c'est ce que le front garde.
            'jeton' => $this->createToken('application-web')->plainTextToken,
            'type' => 'Bearer',
            'utilisateur' => (new UtilisateurResource($this))->resolve(),
        ];
    }

    /**
     * Le back-office est réservé aux administrateurs dont le compte n'est pas suspendu
     * (livrable 4, choix 9).
     */
    public function canAccessPanel(Panel $panel): bool
    {
        // Le Gate « administrer » est défini dans AppServiceProvider : admin et pas suspendu.
        return Gate::forUser($this)->allows('administrer');
    }

    public function getFilamentName(): string
    {
        return $this->pseudo;
    }

    public function estAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function estSuspendu(): bool
    {
        return $this->suspendu_le !== null;
    }

    /** @return HasMany<MarquePage, $this> */
    // Relation 1-n : un membre a plusieurs marque-pages (clé étrangère utilisateur_id).
    // $membre->marquePages lit la liste ; $membre->marquePages() donne une requête
    // sur laquelle on peut enchaîner where(), create()…
    public function marquePages(): HasMany
    {
        return $this->hasMany(MarquePage::class);
    }

    /** @return HasMany<Collection, $this> */
    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class);
    }

    /** @return HasMany<Annotation, $this> */
    public function annotations(): HasMany
    {
        return $this->hasMany(Annotation::class);
    }
}
