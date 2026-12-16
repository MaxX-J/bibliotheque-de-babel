<?php

namespace App\Http\Requests\App;

use App\Exceptions\ErreurApi;
use App\Http\Requests\RequeteApi;
use App\Models\Annotation;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * PATCH /app/moi/annotations/{id} : seuls les champs envoyés changent. L'annotation d'un
 * autre membre répond 404 (AnnotationPolicy), avant toute validation du corps.
 */
class ModifierAnnotationRequest extends RequeteApi
{
    use MessagesDesAnnotations;

    // L'annotation visée, gardée pour ne la chercher qu'une fois (authorize puis contrôleur).
    private ?Annotation $annotation = null;

    public function annotation(): Annotation
    {
        // ??= : la cherche en base seulement au premier appel. $this->route('id') lit {id} dans l'URL.
        return $this->annotation ??= Annotation::trouverOuEchouer($this->route('id'), 'Cette annotation n\'existe pas.');
    }

    public function authorize(): Response
    {
        // Gate::inspect appelle AnnotationPolicy::update et renvoie sa réponse telle quelle :
        // si elle refuse avec denyAsNotFound(), le membre reçoit 404 et non 403.
        return Gate::inspect('update', $this->annotation());
    }

    public function rules(): array
    {
        return [
            // PATCH : chaque champ est facultatif (sometimes), mais s'il est envoyé il ne peut pas
            // être vide (filled).
            'contenu' => ['sometimes', 'filled', 'string', 'max:2000'],
            'est_publique' => ['sometimes', 'boolean:strict'],
        ];
    }

    // Appelée après des règles réussies : un PATCH sans aucun champ à changer est refusé.
    protected function passedValidation(): void
    {
        if (! $this->hasAny(['contenu', 'est_publique'])) {
            throw ErreurApi::une('ERR_INVALID_PARAMETER', null, 'Aucun champ à modifier : contenu ou est_publique.', 422);
        }
    }
}
