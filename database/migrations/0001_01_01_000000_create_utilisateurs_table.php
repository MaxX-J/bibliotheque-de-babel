<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UTILISATEUR (V19, M1, M9, M10, A1, A2, A3).
 */
// Une migration = une classe anonyme (return new class) avec up() pour créer et down()
// pour annuler (php artisan migrate:rollback). Le nom du fichier commence par la date :
// Laravel les joue dans cet ordre et note dans la table migrations celles déjà jouées.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('utilisateurs', function (Blueprint $table) {
            // id() : une clé primaire entière auto-incrémentée (BIGINT UNSIGNED).
            $table->id();
            // unique() : un index qui interdit deux fois la même valeur, garanti par la base
            // même si deux inscriptions arrivent en même temps (le contrôleur vérifie aussi avant).
            $table->string('pseudo', 50)->unique();
            $table->string('email')->unique();
            // Jamais le mot de passe en clair : seulement son hash bcrypt (cast « hashed » du modèle).
            $table->string('mot_de_passe_hache');
            // enum : la base n'accepte que ces valeurs (contrainte CHECK sous SQLite).
            $table->enum('role', ['membre', 'admin'])->default('membre');
            // Une date plutôt qu'un booléen : on sait QUAND le compte a été suspendu. null = actif.
            $table->timestamp('suspendu_le')->nullable();
            $table->timestamp('derniere_connexion_le')->nullable();
            // Colonne technique de Laravel pour « rester connecté » au back-office.
            $table->rememberToken();
            $table->timestamp('cree_le')->nullable();
        });

        // Les sessions du back-office (Filament se connecte par session, l'API par jeton).
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        // down() défait up() dans l'ordre inverse.
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('utilisateurs');
    }
};
