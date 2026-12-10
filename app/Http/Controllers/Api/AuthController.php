<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Requests\Api\UpdatePasswordRequest;
use App\Http\Requests\Api\UpdateProfilePhotoRequest;
use App\Http\Resources\Api\UserResource;
use App\Models\User;
use App\Services\ProfilePhotoService;
use App\Services\UserService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

#[Group('Authentification', 'Connexion, déconnexion et compte de l’utilisateur connecté.', weight: 1)]
class AuthController extends Controller
{
    /**
     * Construit le contrôleur avec la logique de gestion des comptes et des photos de profil.
     */
    public function __construct(
        private UserService $userService,
        private ProfilePhotoService $profilePhotoService,
    ) {}

    /**
     * Authentifie un utilisateur actif et crée un token mobile à durée limitée.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();
        $user = User::query()->where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return response()->json(['message' => 'Identifiants invalides.'], 401);
        }

        if (! $user->actif) {
            return response()->json(['message' => 'Compte désactivé.'], 403);
        }

        $expirationMinutes = (int) config('sanctum.expiration');
        $expiresAt = $expirationMinutes > 0 ? now()->addMinutes($expirationMinutes) : null;
        $token = $user->createToken('mobile', ['*'], $expiresAt)->plainTextToken;

        return response()->json([
            'token' => $token,
            'expires_at' => $expiresAt?->toIso8601String(),
            'user' => UserResource::make($user),
        ]);
    }

    /**
     * Révoque uniquement le token utilisé pour cette requête.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnexion réussie.']);
    }

    /**
     * Révoque tous les tokens de l'utilisateur, sur tous ses appareils.
     */
    public function logoutAll(Request $request): JsonResponse
    {
        $this->userService->revokeTokens($request->user());

        return response()->json(['message' => 'Déconnexion de tous les appareils réussie.']);
    }

    /**
     * Change le mot de passe de l'utilisateur et déconnecte ses autres appareils.
     */
    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        $this->userService->changeOwnPassword(
            $request->user(),
            $request->validated('password'),
            $token instanceof PersonalAccessToken ? (int) $token->getKey() : null,
        );

        return response()->json(['message' => 'Mot de passe modifié. Vos autres appareils ont été déconnectés.']);
    }

    /**
     * Retourne les informations publiques de l'utilisateur authentifié.
     */
    public function me(Request $request): UserResource
    {
        return UserResource::make($request->user());
    }

    /**
     * Remplace la photo de profil de l'utilisateur connecté.
     *
     * Envoyer le fichier en multipart/form-data dans le champ `photo` : JPG, PNG ou WEBP de 2 Mo maximum.
     * L'image est réduite à 256 x 256 px maximum et l'ancienne photo est supprimée.
     */
    public function updatePhoto(UpdateProfilePhotoRequest $request): UserResource
    {
        return UserResource::make(
            $this->profilePhotoService->replace($request->user(), $request->file('photo')),
        );
    }

    /**
     * Supprime la photo de profil de l'utilisateur connecté.
     */
    public function deletePhoto(Request $request): UserResource
    {
        return UserResource::make($this->profilePhotoService->remove($request->user()));
    }
}
