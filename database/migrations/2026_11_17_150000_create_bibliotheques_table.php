<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BIBLIOTHEQUE (A8, A9, V15, V16, V21, M13, B6).
 *
 * Notre bibliothèque est une ligne comme les autres, avec est_locale à vrai (règle 5).
 * Un identifiant stable, une URL qui change ; ni liste blanche ni liste noire (règle 6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bibliotheques', function (Blueprint $table) {
            $table->id();
            // L'identifiant stable d'une bibliothèque (par exemple maxens-babel) ; son URL, elle, peut changer.
            $table->string('identifiant', 40)->unique();
            $table->string('nom');
            $table->text('description')->nullable();
            $table->string('url_actuelle');
            $table->boolean('est_locale')->default(false);
            // Tenu à jour par ClientPair : 3 échecs de suite -> hors_ligne, une réussite -> en_ligne.
            $table->enum('etat', ['en_ligne', 'hors_ligne', 'inconnu'])->default('inconnu');
            $table->unsignedInteger('echecs_consecutifs')->default(0);
            $table->timestamp('dernier_contact_le')->nullable();
            $table->timestamp('vue_annuaire_le')->nullable();
            // char(64) : longueur fixe, celle d'un SHA-256 écrit en hexadécimal.
            $table->char('empreinte_cle', 64)->nullable();
            $table->timestamp('cle_changee_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bibliotheques');
    }
};
