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
        return $this->marquePage ??= MarquePage::trouverOuEchouer($this->route('id'), 'Ce marque-page n\'existe pas.');
    }

    public function authorize(): Response
    {
        return Gate::inspect('update', $this->marquePage());
    }

    public function rules(): array
    {
        return ['titre' => ['present', 'nullable', 'string', 'max:100']];
    }
}
