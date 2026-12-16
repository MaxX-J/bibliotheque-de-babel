<?php

namespace App\Migration;

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\Utilisateur;
use App\Models\Vote;

/**
 * Le fichier d'export d'un compte (M11, règle 20), au format commun babel-export/v1 :
 * le profil sans le mot de passe, et chaque adresse avec l'identifiant de sa bibliothèque.
 */
final class ExportCompte
{
    public const FORMAT = 'babel-export/v1';

    /**
     * @return array<string, mixed>
     */
    public function exporter(Utilisateur $membre): array
    {
        $collections = Collection::query()->where('utilisateur_id', $membre->id)->orderBy('id')->get();
        // flip() inverse clés et valeurs : [12 => 0, 15 => 1]. Un lien court vers une collection
        // s'écrit avec la position de la collection dans le fichier, pas avec notre id interne.
        $indices = $collections->pluck('id')->flip();

        return [
            'format' => self::FORMAT,
            'exporte_le' => now()->toIso8601String(),
            'bibliotheque' => Bibliotheque::locale()->identifiant,
            // Jamais le mot de passe, même haché.
            'profil' => [
                'pseudo' => $membre->pseudo,
                'email' => $membre->email,
                'cree_le' => $membre->cree_le->toIso8601String(),
            ],
            'marque_pages' => MarquePage::query()->with('adresse.bibliotheque')->where('utilisateur_id', $membre->id)->orderBy('id')->get()
                // Chaque adresse part avec l'identifiant de sa bibliothèque : sans elle, une adresse
                // ne veut rien dire ailleurs.
                ->map(fn (MarquePage $m) => self::page($m->adresse) + [
                    'titre' => $m->titre,
                    'cree_le' => $m->cree_le->toIso8601String(),
                ])->all(),
            'collections' => $collections->map(fn (Collection $c) => [
                'nom' => $c->nom,
                'description' => $c->description ?? '',
                'est_publique' => $c->est_publique,
                'pages' => $c->pages()->with('adresse.bibliotheque')->get()
                    ->map(fn (CollectionPage $p) => ['position' => $p->position] + self::page($p->adresse))->all(),
                'cree_le' => $c->cree_le->toIso8601String(),
            ])->all(),
            'annotations' => Annotation::query()->with('adresse.bibliotheque')->where('utilisateur_id', $membre->id)->orderBy('id')->get()
                ->map(fn (Annotation $a) => self::page($a->adresse) + [
                    'contenu' => $a->contenu,
                    'est_publique' => $a->est_publique,
                    'cree_le' => $a->cree_le->toIso8601String(),
                    'maj_le' => $a->maj_le->toIso8601String(),
                ])->all(),
            'votes' => Vote::query()->with('adresse.bibliotheque')->where('utilisateur_id', $membre->id)->orderBy('cree_le')->get()
                ->map(fn (Vote $v) => self::page($v->adresse) + [
                    'valeur' => $v->valeur,
                    'cree_le' => $v->cree_le->toIso8601String(),
                ])->all(),
            'recherches' => Recherche::query()->where('utilisateur_id', $membre->id)->orderBy('id')->get()
                ->map(fn (Recherche $r) => [
                    'texte' => $r->texte,
                    'mode' => $r->mode,
                    'portee' => $r->portee,
                    'cree_le' => $r->cree_le->toIso8601String(),
                ])->all(),
            'liens_courts' => LienCourt::query()->with('adresse.bibliotheque')->where('utilisateur_id', $membre->id)->orderBy('id')->get()
                // Un lien vers la collection d'un autre membre ne peut pas s'écrire avec un
                // indice de ce fichier : il n'est pas exporté (l'import ne reprend pas les liens).
                ->filter(fn (LienCourt $l) => $l->collection_id === null || $indices->has($l->collection_id))
                ->map(fn (LienCourt $l) => [
                    'slug' => $l->slug,
                    'cible' => $l->collection_id !== null
                        ? ['type' => 'collection', 'collection' => $indices[$l->collection_id]]
                        : ['type' => 'adresse'] + self::page($l->adresse),
                    'passage' => $l->passage,
                    'visites' => $l->visites,
                    'expire_le' => $l->expire_le?->toIso8601String(),
                    'cree_le' => $l->cree_le->toIso8601String(),
                ])->values()->all(),
        ];
    }

    /**
     * @return array{bibliotheque: string, adresse: string}
     */
    private static function page(Adresse $adresse): array
    {
        return ['bibliotheque' => $adresse->bibliotheque->identifiant, 'adresse' => $adresse->ecriture()];
    }

    /**
     * babel-export-<identifiant>-<date>.json
     */
    public static function nomDeFichier(): string
    {
        return 'babel-export-'.Bibliotheque::locale()->identifiant.'-'.now()->format('Y-m-d').'.json';
    }
}
