<?php

namespace App\Console\Commands;

use App\Models\Utilisateur;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Le premier administrateur est créé à l'installation, hors interface (livrable 1, A3) ;
 * les suivants sont promus depuis le back-office. Le mot de passe est demandé sans écho.
 */
#[Signature('bibliotheque:admin {email : L\'email de connexion} {--pseudo= : Le pseudo, si le compte n\'existe pas encore}')]
#[Description('Crée un compte administrateur, ou promeut un compte existant')]
class CreerAdministrateur extends Command
{
    public function handle(): int
    {
        // argument('email') : la valeur passée après le nom de la commande.
        $email = Str::lower($this->argument('email'));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->components->error('Cet email n\'est pas valide.');

            return self::FAILURE;
        }

        $compte = Utilisateur::query()->where('email', $email)->first();

        if ($compte !== null) {
            // Le compte existe : on le promeut (et on lève une éventuelle suspension).
            $compte->forceFill(['role' => 'admin', 'suspendu_le' => null])->save();
            $this->components->info("Le compte « {$compte->pseudo} » est maintenant administrateur.");

            return self::SUCCESS;
        }

        // Sans --pseudo, la partie de l'email avant le @.
        $pseudo = $this->option('pseudo') ?: Str::before($email, '@');

        if (Utilisateur::query()->where('pseudo', $pseudo)->exists() || mb_strlen($pseudo) > 30) {
            $this->components->error("Le pseudo « {$pseudo} » est déjà pris ou trop long : choisissez-en un avec --pseudo.");

            return self::FAILURE;
        }

        // secret() : la saisie ne s'affiche pas à l'écran, et le mot de passe ne passe jamais
        // par la ligne de commande (il serait gardé dans l'historique du terminal).
        $motDePasse = (string) $this->secret('Mot de passe (8 caractères au moins)');

        if (mb_strlen($motDePasse) < 8 || $motDePasse !== (string) $this->secret('Le même, encore une fois')) {
            $this->components->error('Les mots de passe sont différents ou trop courts.');

            return self::FAILURE;
        }

        Utilisateur::query()->create([
            'pseudo' => $pseudo,
            'email' => $email,
            // Haché par le cast « hashed » du modèle avant l'enregistrement.
            'mot_de_passe_hache' => $motDePasse,
            'role' => 'admin',
        ]);

        $this->components->info("Administrateur « {$pseudo} » créé. Connexion sur /admin avec {$email}.");

        return self::SUCCESS;
    }
}
