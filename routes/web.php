<?php

use Illuminate\Support\Facades\Route;

// La page d'accueil HTML par défaut de Laravel. L'application des visiteurs est le front
// Angular, qui appelle l'API ; le back-office est sous /admin (Filament).
Route::get('/', function () {
    return view('welcome');
});
