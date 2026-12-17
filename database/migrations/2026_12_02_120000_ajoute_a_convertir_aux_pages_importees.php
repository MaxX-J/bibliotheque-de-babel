<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration d'un compte (M12, règle 20) : une adresse importée garde sa bibliothèque
 * d'origine tant que la conversion n'a pas pu se faire. a_convertir distingue cette adresse
 * d'une page d'ailleurs gardée volontairement (M13), qui, elle, ne se convertit pas.
 */
// Une migration qui MODIFIE des tables existantes (Schema::table) au lieu d'en créer :
// on ne retouche jamais une migration déjà jouée, on en ajoute une nouvelle.
return new class extends Migration
{
    private const TABLES = ['marque_pages', 'collection_pages', 'annotations'];

    public function up(): void
    {
        foreach (self::TABLES as $nom) {
            Schema::table($nom, function (Blueprint $table) {
                // default(false) : les lignes existantes reçoivent false. index() : le job de conversion
                // cherche vite les lignes à true.
                $table->boolean('a_convertir')->default(false)->index();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $nom) {
            Schema::table($nom, function (Blueprint $table) {
                // down() : retirer l'index avant la colonne.
                $table->dropIndex(['a_convertir']);
                $table->dropColumn('a_convertir');
            });
        }
    }
};
