<?php

namespace App\Http\Requests\App;

use App\Http\Requests\RequeteApi;
use App\Models\MarquePage;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * PATCH /app/moi/marque-pages/{id} : change le titre (null le retire). Le marque-page d'un
 * autre membre répond 404 (MarquePagePolicy).
 */
class ModifierMarquePageRequest extends RequeteApi
{
    use MessagesDesMarquePages;

    private ?MarquePage $marquePage = null;

    public function marquePage(): MarquePage
    {
        // Cherché une seule fois, puis réutilisé par le contrôleur ($request->marquePage()).
        return $this->marquePage ??= MarquePage::trouverOuEchouer($this->route('id'), 'Ce marque-page n\'existe pas.');
    }

    public function authorize(): Response
    {
        // MarquePagePolicy : 404 si le marque-page est à un autre membre.
        return Gate::inspect('update', $this->marquePage());
    }

    public function rules(): array
    {
        // present : le champ doit être dans le corps, mais peut valoir null (retirer le titre).
        return ['titre' => ['present', 'nullable', 'string', 'max:100']];
    }
}
