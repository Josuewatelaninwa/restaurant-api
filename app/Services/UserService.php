<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class UserService
{
    /**
     * Construit le service avec la gestion des photos de profil.
     */
    public function __construct(private ProfilePhotoService $profilePhotoService) {}

    /**
     * Modifie un compte du personnel en protégeant l'administrateur connecté et le dernier administrateur actif.
     *
     * Les tokens du compte sont révoqués lorsque son rôle, son état ou son mot de passe change.
     * Si l'administrateur modifie son propre compte, son token courant est conservé.
     *
     * @param  array{name?: string, email?: string, password?: string, role?: string, actif?: bool}  $attributes
     */
    public function updateUser(User $user, array $attributes, User $administrator, ?int $currentTokenId): User
    {
        $isOwnAccount = $user->is($administrator);

        if ($isOwnAccount && array_key_exists('role', $attributes) && $attributes['role'] !== $user->role) {
            abort(403, 'Vous ne pouvez pas modifier votre propre rôle.');
        }

        if ($isOwnAccount && array_key_exists('actif', $attributes) && ! $attributes['actif']) {
            abort(403, 'Vous ne pouvez pas désactiver votre propre compte.');
        }

        return DB::transaction(function () use ($user, $attributes, $isOwnAccount, $currentTokenId): User {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $isRoleChanging = array_key_exists('role', $attributes) && $attributes['role'] !== $lockedUser->role;
            $isBeingDeactivated = array_key_exists('actif', $attributes) && ! $attributes['actif'] && $lockedUser->actif;
            $isPasswordChanging = array_key_exists('password', $attributes);

            if (($isRoleChanging || $isBeingDeactivated) && $this->isActiveAdministrator($lockedUser)) {
                $this->ensureAnotherActiveAdministratorExists($lockedUser);
            }

            $lockedUser->update($attributes);

            if ($isRoleChanging || $isBeingDeactivated || $isPasswordChanging) {
                $this->revokeTokens($lockedUser, $isOwnAccount ? $currentTokenId : null);
            }

            return $lockedUser;
        });
    }

    /**
     * Supprime un compte jamais utilisé dans une commande ou un paiement, ainsi que ses tokens et sa photo.
     *
     * Le fichier de la photo n'est supprimé qu'après la validation de la transaction.
     */
    public function deleteUser(User $user, User $administrator): void
    {
        if ($user->is($administrator)) {
            abort(403, 'Vous ne pouvez pas supprimer votre propre compte.');
        }

        $photoPath = DB::transaction(function () use ($user): ?string {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedUser->orders()->exists() || $lockedUser->payments()->exists()) {
                abort(409, 'Ce compte est lié à des commandes ou des paiements. Désactivez-le plutôt que de le supprimer.');
            }

            if ($this->isActiveAdministrator($lockedUser)) {
                $this->ensureAnotherActiveAdministratorExists($lockedUser);
            }

            $lockedUser->tokens()->delete();
            $lockedUser->delete();

            return $lockedUser->photo;
        });

        $this->profilePhotoService->deleteFile($photoPath);
    }

    /**
     * Change le mot de passe de l'utilisateur connecté et déconnecte ses autres appareils.
     */
    public function changeOwnPassword(User $user, string $newPassword, ?int $currentTokenId): void
    {
        DB::transaction(function () use ($user, $newPassword, $currentTokenId): void {
            $user->update(['password' => $newPassword]);
            $this->revokeTokens($user, $currentTokenId);
        });
    }

    /**
     * Révoque tous les tokens d'un utilisateur, en conservant éventuellement le token indiqué.
     */
    public function revokeTokens(User $user, ?int $exceptTokenId = null): void
    {
        $user->tokens()
            ->when($exceptTokenId !== null, fn ($query) => $query->whereKeyNot($exceptTokenId))
            ->delete();
    }

    /**
     * Indique si le compte est un administrateur actif.
     */
    private function isActiveAdministrator(User $user): bool
    {
        return $user->role === 'admin' && $user->actif;
    }

    /**
     * Refuse l'opération si elle retirerait le dernier administrateur actif.
     */
    private function ensureAnotherActiveAdministratorExists(User $user): void
    {
        $otherActiveAdministratorCount = User::query()
            ->where('role', 'admin')
            ->where('actif', true)
            ->whereKeyNot($user->getKey())
            ->lockForUpdate()
            ->count();

        if ($otherActiveAdministratorCount === 0) {
            abort(409, 'Impossible : l’application doit conserver au moins un administrateur actif.');
        }
    }
}
