<?php

namespace App\Services;

use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
     * Extension du fichier enregistré pour chaque format accepté : le format d'origine est conservé.
     *
     * @var array<int, string>
     */
    private const EXTENSIONS = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];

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
     * Décode l'image, la redimensionne à 256 x 256 px maximum et l'enregistre sous un nom aléatoire.
     *
     * Le réencodage retire aussi les métadonnées EXIF, dont la position GPS des photos de téléphone.
     */
    private function storeResizedPhoto(UploadedFile $photo): string
    {
        $sourcePath = (string) $photo->getRealPath();
        $imageInfo = @getimagesize($sourcePath);
        $imageType = $imageInfo === false ? null : $imageInfo[2];

        $source = match ($imageType) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
            IMAGETYPE_PNG => @imagecreatefrompng($sourcePath),
            IMAGETYPE_WEBP => @imagecreatefromwebp($sourcePath),
            default => false,
        };

        if (! $source instanceof GdImage || $imageType === null) {
            throw ValidationException::withMessages([
                'photo' => 'La photo est illisible ou endommagée.',
            ]);
        }

        if ($imageType === IMAGETYPE_JPEG) {
            $source = $this->applyExifOrientation($source, $sourcePath);
        }

        $contents = $this->encode($this->resize($source, $imageType !== IMAGETYPE_JPEG), $imageType);
        $path = self::DIRECTORY.'/'.Str::random(40).'.'.self::EXTENSIONS[$imageType];

        if (! Storage::disk('public')->put($path, $contents)) {
            throw new RuntimeException('Impossible d’enregistrer la photo de profil.');
        }

        return $path;
    }

    /**
     * Redresse une photo JPEG prise de travers par un téléphone, d'après son orientation EXIF.
     *
     * Les rotations de GD tournent dans le sens inverse des aiguilles d'une montre.
     */
    private function applyExifOrientation(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $orientedImage = match ($orientation) {
            3, 4 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, 270, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        };

        if (! $orientedImage instanceof GdImage) {
            return $image;
        }

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($orientedImage, IMG_FLIP_HORIZONTAL);
        }

        return $orientedImage;
    }

    /**
     * Réduit l'image pour qu'elle tienne dans 256 x 256 px en gardant ses proportions, sans jamais l'agrandir.
     */
    private function resize(GdImage $source, bool $keepsTransparency): GdImage
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = min(1, self::MAX_DIMENSION / max($sourceWidth, $sourceHeight));
        $targetWidth = max(1, (int) round($sourceWidth * $scale));
        $targetHeight = max(1, (int) round($sourceHeight * $scale));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

        if (! $canvas instanceof GdImage) {
            throw new RuntimeException('Impossible de préparer la photo de profil.');
        }

        if ($keepsTransparency) {
            imagepalettetotruecolor($source);
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        }

        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);

        return $canvas;
    }

    /**
     * Encode l'image dans son format d'origine et retourne les octets du fichier.
     */
    private function encode(GdImage $image, int $imageType): string
    {
        ob_start();

        try {
            $isEncoded = match ($imageType) {
                IMAGETYPE_JPEG => imagejpeg($image, null, 85),
                IMAGETYPE_PNG => imagepng($image, null, 6),
                IMAGETYPE_WEBP => imagewebp($image, null, 85),
                default => false,
            };
            $contents = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        if (! $isEncoded || ! is_string($contents) || $contents === '') {
            throw new RuntimeException('Impossible de préparer la photo de profil.');
        }

        return $contents;
    }
}
