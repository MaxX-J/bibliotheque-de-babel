<?php

namespace App\Moderation;

use App\Models\Annotation;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use App\Models\Utilisateur;
use Illuminate\Support\Facades\DB;

/**
 * La file des signalements (A4, règles 13 et 14) : masquer ou rétablir le contenu publié,
 * ou rejeter le signalement. On ne masque jamais une page, seulement ce qui est publié.
 *
 * Masquer, c'est dater (masque_le) ; rétablir, c'est remettre la date à nul. Le signalement
 * traité garde qui a décidé, et quand. Les autres signalements en attente sur le même
 * contenu sont traités avec lui.
 */
final class Signalements
{
    public function masquer(Signalement $signalement, Utilisateur $admin): void
    {
        $this->decider($signalement, $admin, 'traite', now());
    }

    public function retablir(Signalement $signalement, Utilisateur $admin): void
    {
        $this->decider($signalement, $admin, 'traite', null);
    }

    // false (et non null) : rejeter ne touche pas du tout au contenu.
    public function rejeter(Signalement $signalement, Utilisateur $admin): void
    {
        $this->decider($signalement, $admin, 'rejete', false);
    }

    /**
     * Le contenu visé : une annotation, une collection ou un lien court.
     */
    public static function cible(Signalement $signalement): Annotation|Collection|LienCourt|null
    {
        return match (true) {
            $signalement->annotation_id !== null => Annotation::query()->find($signalement->annotation_id),
            $signalement->collection_id !== null => Collection::query()->find($signalement->collection_id),
            $signalement->lien_court_id !== null => LienCourt::query()->find($signalement->lien_court_id),
            default => null,
        };
    }

    /**
     * @param  \DateTimeInterface|false|null  $masqueLe  false : ne pas toucher au contenu
     */
    private function decider(Signalement $signalement, Utilisateur $admin, string $statut, mixed $masqueLe): void
    {
        // Masquer le contenu et clore les signalements : tout ou rien (transaction).
        DB::transaction(function () use ($signalement, $admin, $statut, $masqueLe) {
            $cible = self::cible($signalement);

            if ($masqueLe !== false && $cible !== null) {
                $cible->forceFill(['masque_le' => $masqueLe])->save();
            }

            // Ce signalement, plus (si on masque ou rétablit) les autres signalements en attente
            // sur le même contenu : traités ensemble, en un seul UPDATE.
            $memeCible = Signalement::query()
                ->whereKey($signalement->id)
                ->when($masqueLe !== false, fn ($requete) => $requete->orWhere(fn ($autres) => $autres
                    ->where('statut', 'en_attente')
                    ->where('annotation_id', $signalement->annotation_id)
                    ->where('collection_id', $signalement->collection_id)
                    ->where('lien_court_id', $signalement->lien_court_id)));

            $memeCible->update(['statut' => $statut, 'traite_par_id' => $admin->id, 'traite_le' => now()]);
        });
    }
}
