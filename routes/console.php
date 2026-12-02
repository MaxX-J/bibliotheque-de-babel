<?php

use Illuminate\Support\Facades\Schedule;

// S'annoncer à l'annuaire toutes les 5 minutes : un pair est en ligne s'il s'est annoncé
// depuis moins de 15 minutes. Pendant le développement : php artisan schedule:work.
Schedule::command('bibliotheque:annoncer')->everyFiveMinutes()->withoutOverlapping();
