<?php

use App\Jobs\ConvertirAdressesImportees;
use App\Jobs\ReverifierPublications;
use Illuminate\Support\Facades\Schedule;

// S'annoncer à l'annuaire toutes les 5 minutes : un pair est en ligne s'il s'est annoncé
// depuis moins de 15 minutes. Pendant le développement : php artisan schedule:work.
Schedule::command('bibliotheque:annoncer')->everyFiveMinutes()->withoutOverlapping();

// Relever les textes bannis des pairs (B5) : ils arrivent « proposés » à l'administrateur (A7).
Schedule::command('bibliotheque:relever-textes-bannis')->everyFifteenMinutes()->withoutOverlapping();

// Revoir les pages publiées qu'un pair n'avait pas pu nous montrer (livrable 3, étape 2).
Schedule::job(new ReverifierPublications)->hourly();

// Retenter la conversion des adresses importées dont l'origine ne répondait pas (M12).
Schedule::job(new ConvertirAdressesImportees)->hourly();
