<?php

namespace App\Filament\Pages;

use App\Bibliotheque\Reglages as LesReglages;
use App\Models\Bibliotheque;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Configurer la bibliothèque (A8 : nom, description, inscriptions ; A10 : quota de l'API
 * publique). Le nom et la description sont sur la ligne locale de BIBLIOTHEQUE, le reste dans
 * REGLAGE (règle 22). Ni la clé du moteur ni le jeton réseau : ils restent dans le .env.
 *
 * @property-read Schema $form
 */
// Une page Filament libre (pas liée à un seul modèle) : un formulaire de réglages.
class Reglages extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Réglages';

    protected static ?string $title = 'Réglages de la bibliothèque';

    protected static ?int $navigationSort = 5;

    /** @var array<string, mixed>|null */
    // Les valeurs du formulaire (Livewire garde cette propriété entre le navigateur et le serveur).
    public ?array $data = [];

    // mount() : appelée à l'ouverture de la page, remplit le formulaire avec les valeurs actuelles.
    public function mount(): void
    {
        $locale = Bibliotheque::locale();

        $this->form->fill([
            'nom' => $locale->nom,
            'description' => $locale->description,
            'inscriptions_ouvertes' => LesReglages::inscriptionsOuvertes(),
            'quota_par_minute' => LesReglages::quotaParMinute(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            // Les champs du formulaire sont rangés dans $this->data.
            ->statePath('data')
            ->components([
                Section::make('Identité')
                    ->description('Publiée sur GET /identite et GET /app/infos (page « À propos »).')
                    ->schema([
                        TextInput::make('nom')->required()->maxLength(100),
                        Textarea::make('description')->maxLength(1000)->rows(4),
                    ]),
                Section::make('Accès')
                    ->schema([
                        Toggle::make('inscriptions_ouvertes')->label('Inscriptions ouvertes')
                            ->helperText('Fermées : POST /app/auth/inscription répond 403 ERR_REGISTRATION_CLOSED.'),
                        TextInput::make('quota_par_minute')->label('Quota de l\'API publique')
                            // La validation du formulaire : un entier d'au moins 60 (le minimum du contrat).
                            ->numeric()->integer()->required()->minValue(60)->maxValue(100000)->suffix('requêtes par minute et par IP')
                            ->helperText('Le contrat impose au moins 60. Au-delà : 429 avec Retry-After.'),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([Action::make('save')->label('Enregistrer')->submit('save')]),
                ]),
        ]);
    }

    public function save(): void
    {
        // getState() valide le formulaire et renvoie les valeurs (erreurs affichées sinon).
        $donnees = $this->form->getState();

        Bibliotheque::locale()->forceFill([
            'nom' => $donnees['nom'],
            'description' => filled($donnees['description']) ? $donnees['description'] : null,
        ])->save();
        LesReglages::ouvrirLesInscriptions((bool) $donnees['inscriptions_ouvertes']);
        LesReglages::ecrire(LesReglages::QUOTA_PAR_MINUTE, (string) max(60, (int) $donnees['quota_par_minute']));

        Notification::make()->title('Réglages enregistrés.')->success()->send();
    }
}
