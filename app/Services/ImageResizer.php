<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Réduit et réencode avec GD les images envoyées (photos de profil, images des plats).
 *
 * Le réencodage retire aussi les métadonnées EXIF, dont la position GPS des photos de téléphone,
 * et tout contenu caché dans le fichier d'origine.
 */
class ImageResizer
{
    /**
     * Plus grand côté accepté avant réduction, en pixels : au-delà, GD aurait besoin de trop de mémoire.
     */
    public const MAX_SOURCE_DIMENSION = 6000;

    /**
     * Qualité de réencodage JPEG et WEBP, de 0 à 100.
     */
    private const QUALITY = 85;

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
     * Décode l'image, la redresse, la réduit pour tenir dans un carré de `$maxDimension` pixels
     * et l'enregistre sur le disque public sous un nom aléatoire. Retourne le chemin enregistré.
     *
     * Une petite image n'est jamais agrandie. Une image illisible lève une erreur de validation
     * sur le champ `$field`, avec le message `$unreadableMessage`.
     */
    public function storeResized(
        UploadedFile $file,
        string $directory,
        int $maxDimension,
        string $field,
        string $unreadableMessage,
    ): string {
        $sourcePath = (string) $file->getRealPath();
        $imageInfo = @getimagesize($sourcePath);
        $imageType = $imageInfo === false ? null : $imageInfo[2];
        $source = match ($imageType) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
            IMAGETYPE_PNG => @imagecreatefrompng($sourcePath),
            IMAGETYPE_WEBP => @imagecreatefromwebp($sourcePath),
            default => false,
        };

        if (! $source instanceof GdImage || $imageType === null) {
            throw ValidationException::withMessages([$field => $unreadableMessage]);
        }

        if ($imageType === IMAGETYPE_JPEG) {
            $source = $this->applyExifOrientation($source, $sourcePath);
        }

        $contents = $this->encode(
            $this->resize($source, $maxDimension, $imageType !== IMAGETYPE_JPEG),
            $imageType,
        );
        $path = $directory.'/'.Str::random(40).'.'.self::EXTENSIONS[$imageType];

        if (! Storage::disk('public')->put($path, $contents)) {
            throw new RuntimeException('Impossible d’enregistrer l’image « '.$path.' ».');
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
     * Réduit l'image pour qu'elle tienne dans le carré demandé en gardant ses proportions, sans jamais l'agrandir.
     */
    private function resize(GdImage $source, int $maxDimension, bool $keepsTransparency): GdImage
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = min(1, $maxDimension / max($sourceWidth, $sourceHeight));
        $targetWidth = max(1, (int) round($sourceWidth * $scale));
        $targetHeight = max(1, (int) round($sourceHeight * $scale));
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

        if (! $canvas instanceof GdImage) {
            throw new RuntimeException('Impossible de préparer l’image.');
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
                IMAGETYPE_JPEG => imagejpeg($image, null, self::QUALITY),
                IMAGETYPE_PNG => imagepng($image, null, 6),
                IMAGETYPE_WEBP => imagewebp($image, null, self::QUALITY),
                default => false,
            };
            $contents = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        if (! $isEncoded || ! is_string($contents) || $contents === '') {
            throw new RuntimeException('Impossible de préparer l’image.');
        }

        return $contents;
    }
}
