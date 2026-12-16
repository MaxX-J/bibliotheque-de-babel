<?php

use App\Jobs\ConvertirAdressesImportees;
use App\Jobs\ReverifierPublications;
use Illuminate\Support\Facades\Schedule;

/*
| Le planificateur (scheduler) : les tâches répétées de la bibliothèque.
| En production, une seule ligne cron lance « php artisan schedule:run » chaque minute,
| et Laravel décide lui-même quelles tâches de cette liste doivent tourner.
| withoutOverlapping() : si la tâche précédente n'est pas finie, on n'en relance pas une autre.
| Schedule::command lance une commande Artisan ; Schedule::job dépose un job dans la file.
*/

// S'annoncer à l'annuaire toutes les 5 minutes : un pair est en ligne s'il s'est annoncé
// depuis moins de 15 minutes. Pendant le développement : php artisan schedule:work.
Schedule::command('bibliotheque:annoncer')->everyFiveMinutes()->withoutOverlapping();

// Relever les textes bannis des pairs (B5) : ils arrivent « proposés » à l'administrateur (A7).
Schedule::command('bibliotheque:relever-textes-bannis')->everyFifteenMinutes()->withoutOverlapping();

// Revoir les pages publiées qu'un pair n'avait pas pu nous montrer (livrable 3, étape 2).
Schedule::job(new ReverifierPublications)->hourly();

// Retenter la conversion des adresses importées dont l'origine ne répondait pas (M12).
Schedule::job(new ConvertirAdressesImportees)->hourly();
