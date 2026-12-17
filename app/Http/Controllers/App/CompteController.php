<?php

namespace App\Http\Controllers\App;

use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ConnexionRequest;
use App\Http\Requests\App\InscriptionRequest;
use App\Http\Requests\App\ModifierCompteRequest;
use App\Http\Requests\App\SupprimerCompteRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\Utilisateur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Les comptes : inscription, connexion, profil, suppression (V19, M1, M9, M10).
 *
 * Un compte est local à cette bibliothèque. La session est un jeton d'API Sanctum.
 * Pas de cookie ni de session PHP : le front garde le jeton et l'envoie dans l'en-tête
 * Authorization: Bearer <jeton> à chaque appel.
 */
class CompteController extends Controller
{
    /**
     * POST /app/auth/inscription : crée un compte de membre et ouvre une session (V19).
     */
    public function inscription(InscriptionRequest $request): JsonResponse
    {
        // InscriptionRequest a déjà vérifié le format (email, pseudo, mot de passe de 8
        // caractères au moins) et que les inscriptions sont ouvertes.
        $donnees = $request->validated();

        // L'email est rangé en minuscules : Max@x.fr et max@x.fr sont le même compte.
        $email = Str::lower($donnees['email']);
        // 409 ERR_ALREADY_EXISTS si le pseudo ou l'email est déjà pris.
        self::exigerPseudoLibre($donnees['pseudo']);
        self::exigerEmailLibre($email);

        $utilisateur = Utilisateur::query()->create([
            'pseudo' => $donnees['pseudo'],
            'email' => $email,
            // Le mot de passe en clair est donné ici, mais le cast « hashed » du modèle
            // le hache (bcrypt) avant l'écriture : la base ne voit jamais le clair.
            'mot_de_passe_hache' => $donnees['mot_de_passe'],
            // Toujours « membre » : le client ne peut pas se donner le rôle admin.
            'role' => 'membre',
        ]);

        // Renvoie { jeton, utilisateur } : le membre est connecté dès l'inscription.
        return response()->json($utilisateur->ouvrirUneSession(), 201);
    }

    /**
     * POST /app/auth/connexion : email inconnu ou mot de passe faux donnent la même 401,
     * sans dire lequel. Un compte suspendu reçoit 403 (M1, A2).
     */
    public function connexion(ConnexionRequest $request): JsonResponse
    {
        $donnees = $request->validated();

        $utilisateur = Utilisateur::query()->where('email', Str::lower($donnees['email']))->first();

        // Hash::check compare le mot de passe envoyé au hash stocké (on ne « déchiffre » jamais).
        // Une seule erreur pour les deux cas : un attaquant ne peut pas savoir si l'email existe.
        if ($utilisateur === null || ! Hash::check($donnees['mot_de_passe'], $utilisateur->mot_de_passe_hache)) {
            throw ErreurApi::identifiantsIncorrects();
        }

        // Le mot de passe est bon mais l'administrateur a suspendu le compte : 403.
        if ($utilisateur->estSuspendu()) {
            throw ErreurApi::compteSuspendu();
        }

        // Crée un nouveau jeton Sanctum (une ligne dans personal_access_tokens).
        return response()->json($utilisateur->ouvrirUneSession());
    }

    /**
     * POST /app/auth/deconnexion : révoque le jeton utilisé pour cet appel.
     */
    public function deconnexion(Request $request): Response
    {
        // currentAccessToken() : le jeton qui a servi pour CETTE requête. Les autres
        // appareils du membre restent connectés.
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    /**
     * GET /app/moi
     */
    public function moi(Request $request): JsonResponse
    {
        // $request->user() : le membre chargé par auth:sanctum à partir du jeton.
        // La Resource choisit les champs renvoyés : jamais le hash du mot de passe.
        return (new UtilisateurResource($request->user()))->response();
    }

    /**
     * PATCH /app/moi : seuls les champs envoyés changent. L'email et le mot de passe
     * demandent le mot de passe actuel (M9).
     */
    public function modifier(ModifierCompteRequest $request): JsonResponse
    {
        /** @var Utilisateur $utilisateur */
        $utilisateur = $request->user();
        $donnees = $request->validated();

        // Changer l'email ou le mot de passe est sensible : quelqu'un qui a volé un jeton
        // ne doit pas pouvoir prendre le compte. On redemande donc le mot de passe actuel.
        if (isset($donnees['email']) || isset($donnees['mot_de_passe'])) {
            if (! Hash::check($donnees['mot_de_passe_actuel'], $utilisateur->mot_de_passe_hache)) {
                throw ErreurApi::identifiantsIncorrects();
            }
        }

        // On ne vérifie le doublon que si le pseudo change vraiment (sinon il serait
        // « déjà pris »… par le membre lui-même).
        if (isset($donnees['pseudo']) && $donnees['pseudo'] !== $utilisateur->pseudo) {
            self::exigerPseudoLibre($donnees['pseudo']);
            $utilisateur->pseudo = $donnees['pseudo'];
        }

        if (isset($donnees['email']) && Str::lower($donnees['email']) !== $utilisateur->email) {
            self::exigerEmailLibre(Str::lower($donnees['email']));
            $utilisateur->email = Str::lower($donnees['email']);
        }

        if (isset($donnees['mot_de_passe'])) {
            // Haché automatiquement par le cast « hashed » au moment du save().
            $utilisateur->mot_de_passe_hache = $donnees['mot_de_passe'];
            // Un nouveau mot de passe ferme les autres sessions, pas celle en cours.
            $utilisateur->tokens()->whereKeyNot($utilisateur->currentAccessToken()->getKey())->delete();
        }

        // Un seul UPDATE SQL pour tous les champs modifiés (Eloquent n'écrit que ce qui a changé).
        $utilisateur->save();

        return (new UtilisateurResource($utilisateur))->response();
    }

    /**
     * DELETE /app/moi : supprime le compte et ses données ; ses signalements restent,
     * sans auteur (M10, règle 19). Toutes ses sessions sont fermées.
     */
    public function supprimer(SupprimerCompteRequest $request): Response
    {
        /** @var Utilisateur $utilisateur */
        $utilisateur = $request->user();
        $donnees = $request->validated();

        // Action irréversible : le mot de passe est obligatoire.
        if (! Hash::check($donnees['mot_de_passe'], $utilisateur->mot_de_passe_hache)) {
            throw ErreurApi::identifiantsIncorrects();
        }

        // Transaction : les deux suppressions réussissent ensemble ou pas du tout.
        // Les marque-pages, collections, votes… partent avec le compte (cascade en base) ;
        // les signalements gardent leur ligne avec auteur_id à NULL (nullOnDelete).
        DB::transaction(function () use ($utilisateur) {
            $utilisateur->tokens()->delete();
            $utilisateur->delete();
        });

        return response()->noContent();
    }

    /** 409 ERR_ALREADY_EXISTS si un autre compte a déjà ce pseudo. */
    private static function exigerPseudoLibre(string $pseudo): void
    {
        if (Utilisateur::query()->where('pseudo', $pseudo)->exists()) {
            throw ErreurApi::doublon('pseudo', 'Ce pseudo est déjà pris.');
        }
    }

    /** 409 ERR_ALREADY_EXISTS si un autre compte a déjà cet email. */
    private static function exigerEmailLibre(string $email): void
    {
        if (Utilisateur::query()->where('email', $email)->exists()) {
            throw ErreurApi::doublon('email', 'Un compte utilise déjà cet email.');
        }
    }
}
