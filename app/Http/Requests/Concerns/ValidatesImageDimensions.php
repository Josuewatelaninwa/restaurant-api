<?php

namespace App\Http\Requests\Concerns;

use App\Services\ImageResizer;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

/**
 * Vérifie qu'une image envoyée est lisible et pas trop grande pour être réduite par GD.
 */
trait ValidatesImageDimensions
{
    /**
     * Retourne la vérification à placer dans `after()` pour le champ indiqué.
     *
     * Elle ne fait rien si le champ est absent ou a déjà une erreur.
     *
     * @return Closure(Validator): void
     */
    protected function imageDimensionsCheck(string $field, string $unreadableMessage, string $tooLargeMessage): Closure
    {
        return function (Validator $validator) use ($field, $unreadableMessage, $tooLargeMessage): void {
            $file = $this->file($field);

            if (! $file instanceof UploadedFile || $validator->errors()->has($field)) {
                return;
            }

            $dimensions = @getimagesize((string) $file->getRealPath());

            if ($dimensions === false || $dimensions[0] < 1 || $dimensions[1] < 1) {
                $validator->errors()->add($field, $unreadableMessage);

                return;
            }

            if (max($dimensions[0], $dimensions[1]) > ImageResizer::MAX_SOURCE_DIMENSION) {
                $validator->errors()->add($field, $tooLargeMessage);
            }
        };
    }
}
