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
 */
class CompteController extends Controller
{
    /**
     * POST /app/auth/inscription : crée un compte de membre et ouvre une session (V19).
     */
    public function inscription(InscriptionRequest $request): JsonResponse
    {
        $donnees = $request->validated();

        $email = Str::lower($donnees['email']);
        self::exigerPseudoLibre($donnees['pseudo']);
        self::exigerEmailLibre($email);

        $utilisateur = Utilisateur::query()->create([
            'pseudo' => $donnees['pseudo'],
            'email' => $email,
            'mot_de_passe_hache' => $donnees['mot_de_passe'],
            'role' => 'membre',
        ]);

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

        if ($utilisateur === null || ! Hash::check($donnees['mot_de_passe'], $utilisateur->mot_de_passe_hache)) {
            throw ErreurApi::identifiantsIncorrects();
        }

        if ($utilisateur->estSuspendu()) {
            throw ErreurApi::compteSuspendu();
        }

        return response()->json($utilisateur->ouvrirUneSession());
    }

    /**
     * POST /app/auth/deconnexion : révoque le jeton utilisé pour cet appel.
     */
    public function deconnexion(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    /**
     * GET /app/moi
     */
    public function moi(Request $request): JsonResponse
    {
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

        if (isset($donnees['email']) || isset($donnees['mot_de_passe'])) {
            if (! Hash::check($donnees['mot_de_passe_actuel'], $utilisateur->mot_de_passe_hache)) {
                throw ErreurApi::identifiantsIncorrects();
            }
        }

        if (isset($donnees['pseudo']) && $donnees['pseudo'] !== $utilisateur->pseudo) {
            self::exigerPseudoLibre($donnees['pseudo']);
            $utilisateur->pseudo = $donnees['pseudo'];
        }

        if (isset($donnees['email']) && Str::lower($donnees['email']) !== $utilisateur->email) {
            self::exigerEmailLibre(Str::lower($donnees['email']));
            $utilisateur->email = Str::lower($donnees['email']);
        }

        if (isset($donnees['mot_de_passe'])) {
            $utilisateur->mot_de_passe_hache = $donnees['mot_de_passe'];
            // Un nouveau mot de passe ferme les autres sessions, pas celle en cours.
            $utilisateur->tokens()->whereKeyNot($utilisateur->currentAccessToken()->getKey())->delete();
        }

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

        if (! Hash::check($donnees['mot_de_passe'], $utilisateur->mot_de_passe_hache)) {
            throw ErreurApi::identifiantsIncorrects();
        }

        DB::transaction(function () use ($utilisateur) {
            $utilisateur->tokens()->delete();
            $utilisateur->delete();
        });

        return response()->noContent();
    }

    private static function exigerPseudoLibre(string $pseudo): void
    {
        if (Utilisateur::query()->where('pseudo', $pseudo)->exists()) {
            throw ErreurApi::doublon('pseudo', 'Ce pseudo est déjà pris.');
        }
    }

    private static function exigerEmailLibre(string $email): void
    {
        if (Utilisateur::query()->where('email', $email)->exists()) {
            throw ErreurApi::doublon('email', 'Un compte utilise déjà cet email.');
        }
    }
}
