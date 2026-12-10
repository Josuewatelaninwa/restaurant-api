<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreUserRequest;
use App\Http\Requests\Api\UpdateProfilePhotoRequest;
use App\Http\Requests\Api\UpdateUserRequest;
use App\Http\Resources\Api\UserResource;
use App\Models\User;
use App\Services\ProfilePhotoService;
use App\Services\UserService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Laravel\Sanctum\PersonalAccessToken;

#[Group('Utilisateurs', 'Comptes du personnel, réservés à l’administrateur.', weight: 2)]
class UserController extends Controller
{
    /**
     * Construit le contrôleur avec la logique de gestion des comptes et des photos de profil.
     */
    public function __construct(
        private UserService $userService,
        private ProfilePhotoService $profilePhotoService,
    ) {}

    /**
     * Recherche, filtre, trie et pagine les comptes du personnel.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $users = User::query();
        $search = $request->query('search');

        if (is_string($search) && $search !== '') {
            $users->where(function (Builder $query) use ($search): void {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        $role = $request->query('role');

        if (is_string($role) && in_array($role, User::ROLES, true)) {
            $users->where('role', $role);
        }

        $activeState = $request->query('actif');

        if (is_string($activeState) && in_array(strtolower($activeState), ['0', '1', 'true', 'false'], true)) {
            $users->where('actif', in_array(strtolower($activeState), ['1', 'true'], true));
        }

        $requestedSort = $request->query('sort');
        $sort = is_string($requestedSort) && in_array($requestedSort, ['name', 'email', 'role', 'created_at'], true)
            ? $requestedSort
            : 'name';
        $requestedDirection = $request->query('direction');
        $direction = is_string($requestedDirection) && in_array(strtolower($requestedDirection), ['asc', 'desc'], true)
            ? strtolower($requestedDirection)
            : 'asc';
        $perPage = min(max($request->integer('per_page', 20), 1), 100);

        return UserResource::collection(
            $users->orderBy($sort, $direction)->orderBy('id')->paginate($perPage)->withQueryString(),
        );
    }

    /**
     * Crée un compte du personnel avec une réponse 201.
     */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $attributes = $request->safe()->except('password_confirmation');

        if (array_key_exists('actif', $attributes)) {
            $attributes['actif'] = $request->boolean('actif');
        }

        $user = User::query()->create($attributes)->refresh();

        return UserResource::make($user)->response()->setStatusCode(201);
    }

    /**
     * Retourne un compte du personnel.
     */
    public function show(User $user): UserResource
    {
        return UserResource::make($user);
    }

    /**
     * Modifie un compte et révoque ses tokens si son rôle, son état ou son mot de passe change.
     */
    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $updatedUser = $this->userService->updateUser(
            $user,
            $request->userAttributes(),
            $request->user(),
            $this->currentTokenId($request),
        );

        return UserResource::make($updatedUser);
    }

    /**
     * Supprime un compte jamais utilisé dans une commande ou un paiement.
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->userService->deleteUser($user, $request->user());

        return response()->json(['message' => 'Utilisateur supprimé.']);
    }

    /**
     * Remplace la photo de profil de n'importe quel compte.
     *
     * Envoyer le fichier en multipart/form-data dans le champ `photo` : JPG, PNG ou WEBP de 2 Mo maximum.
     * L'image est réduite à 256 x 256 px maximum et l'ancienne photo est supprimée.
     */
    public function updatePhoto(UpdateProfilePhotoRequest $request, User $user): UserResource
    {
        return UserResource::make($this->profilePhotoService->replace($user, $request->file('photo')));
    }

    /**
     * Supprime la photo de profil de n'importe quel compte.
     */
    public function deletePhoto(User $user): UserResource
    {
        return UserResource::make($this->profilePhotoService->remove($user));
    }

    /**
     * Retourne l'identifiant du token Sanctum utilisé pour la requête, s'il existe.
     */
    private function currentTokenId(Request $request): ?int
    {
        $token = $request->user()?->currentAccessToken();

        return $token instanceof PersonalAccessToken ? (int) $token->getKey() : null;
    }
}
