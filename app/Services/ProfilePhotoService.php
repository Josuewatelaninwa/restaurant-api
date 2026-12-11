<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProfilePhotoService
{
    /**
     * Plus grand côté de la photo enregistrée, en pixels.
     */
    public const MAX_DIMENSION = 256;

    /**
     * Dossier des photos de profil sur le disque public.
     */
    private const DIRECTORY = 'users';

    /**
     * Construit le service avec la réduction d'images commune aux photos et aux plats.
     */
    public function __construct(private ImageResizer $imageResizer) {}

    /**
     * Redimensionne la photo, l'associe au compte puis supprime l'ancien fichier.
     *
     * Si l'enregistrement en base échoue, le nouveau fichier est supprimé pour ne laisser aucun orphelin.
     */
    public function replace(User $user, UploadedFile $photo): User
    {
        $newPath = $this->storeResizedPhoto($photo);

        try {
            [$updatedUser, $previousPath] = $this->savePhotoPath($user, $newPath);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($newPath);

            throw $exception;
        }

        $this->deleteFile($previousPath);

        return $updatedUser;
    }

    /**
     * Retire la photo du compte puis supprime son fichier.
     */
    public function remove(User $user): User
    {
        [$updatedUser, $previousPath] = $this->savePhotoPath($user, null);

        $this->deleteFile($previousPath);

        return $updatedUser;
    }

    /**
     * Supprime un fichier de photo du disque public.
     *
     * Un échec est signalé dans les logs sans faire échouer la requête : le compte est déjà à jour
     * et un fichier orphelin ne gêne pas le fonctionnement de l'application.
     */
    public function deleteFile(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        if (! Storage::disk('public')->delete($path)) {
            report(new RuntimeException('Impossible de supprimer la photo de profil « '.$path.' ».'));
        }
    }

    /**
     * Enregistre le nouveau chemin sous verrou et retourne le compte à jour avec l'ancien chemin.
     *
     * @return array{0: User, 1: string|null}
     */
    private function savePhotoPath(User $user, ?string $path): array
    {
        return DB::transaction(function () use ($user, $path): array {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $previousPath = $lockedUser->photo;
            $lockedUser->update(['photo' => $path]);

            return [$lockedUser, $previousPath];
        });
    }

    /**
     * Réduit la photo à 256 x 256 px maximum et l'enregistre sous un nom aléatoire.
     */
    private function storeResizedPhoto(UploadedFile $photo): string
    {
        return $this->imageResizer->storeResized(
            $photo,
            self::DIRECTORY,
            self::MAX_DIMENSION,
            'photo',
            'La photo est illisible ou endommagée.',
        );
    }
}
