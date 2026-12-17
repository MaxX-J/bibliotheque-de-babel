<?php

namespace App\Models;

use App\Bibliotheque\Adresse as AdresseValide;
use Database\Factories\AdresseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une adresse enregistrée : une page ou un livre (page nulle), dans une bibliothèque.
 * Toutes les tables qui désignent une page pointent ici (règle 2). Aucun texte de page (règle 1).
 */
#[Fillable(['bibliotheque_id', 'hexagone', 'mur', 'etagere', 'volume', 'page', 'empreinte', 'empreinte_livre', 'texte_banni_id'])]
// Une adresse enregistrée (une page ou un livre, d'ici ou d'un pair). On ne l'enregistre
// que lorsqu'un membre s'en sert (vote, marque-page, annotation, collection, lien) :
// les pages elles-mêmes ne sont jamais stockées, le moteur les calcule.
class Adresse extends Model
{
    /** @use HasFactory<AdresseFactory> */
    use HasFactory;

    public const CREATED_AT = 'cree_le';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'mur' => 'integer',
            'etagere' => 'integer',
            'volume' => 'integer',
            'page' => 'integer',
        ];
    }

    /**
     * Retrouve ou enregistre une adresse déjà validée (F5), dans une bibliothèque.
     */
    public static function enregistrer(Bibliotheque $bibliotheque, AdresseValide $adresse): self
    {
        // firstOrCreate : cherche avec le 1er tableau ; si rien n'est trouvé, crée la ligne avec
        // les deux tableaux réunis. La clé unique (bibliotheque_id, empreinte) évite les doublons.
        return self::query()->firstOrCreate(
            ['bibliotheque_id' => $bibliotheque->id, 'empreinte' => self::empreinteDe($adresse)],
            [
                'hexagone' => $adresse->hexagone,
                'mur' => $adresse->mur,
                'etagere' => $adresse->etagere,
                'volume' => $adresse->volume,
                'page' => $adresse->page,
                'empreinte_livre' => self::empreinteDe($adresse->livre()),
            ],
        );
    }

    /**
     * SHA-256 de l'adresse écrite sous sa forme valide (règles 2 et 3).
     */
    public static function empreinteDe(AdresseValide $adresse): string
    {
        // L'hexagone peut faire des milliers de caractères : on indexe son empreinte SHA-256
        // (64 caractères) plutôt que l'adresse entière.
        return hash('sha256', (string) $adresse);
    }

    // La ligne de la base redevient un objet AdresseValide (règles du contrat, écriture).
    public function valeur(): AdresseValide
    {
        return new AdresseValide($this->hexagone, $this->mur, $this->etagere, $this->volume, $this->page);
    }

    public function ecriture(): string
    {
        return (string) $this->valeur();
    }

    /** @return BelongsTo<Bibliotheque, $this> */
    public function bibliotheque(): BelongsTo
    {
        return $this->belongsTo(Bibliotheque::class);
    }

    /** @return BelongsTo<TexteBanni, $this> */
    // Rempli quand la page contient un texte banni appliqué : la page reste lisible, mais
    // ce que nos membres y ont publié est masqué (règle 18).
    public function texteBanni(): BelongsTo
    {
        return $this->belongsTo(TexteBanni::class);
    }
}
