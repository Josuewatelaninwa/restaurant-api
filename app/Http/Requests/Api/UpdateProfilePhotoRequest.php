<?php

namespace App\Http\Requests\Api;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class UpdateProfilePhotoRequest extends FormRequest
{
    /**
     * Plus grand côté accepté, en pixels, avant le redimensionnement.
     *
     * Au-delà, GD aurait besoin de trop de mémoire pour décoder l'image.
     */
    public const MAX_SOURCE_DIMENSION = 6000;

    /**
     * Autorise l'envoi : /me/photo est réservé au compte connecté et /users/{user}/photo au middleware admin.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Définit les règles de validation de la photo de profil envoyée en multipart.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    /**
     * Vérifie que l'image est lisible et que ses dimensions restent raisonnables.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('photo')) {
                    return;
                }

                $photo = $this->file('photo');
                $dimensions = $photo instanceof UploadedFile ? @getimagesize($photo->getRealPath()) : false;

                if ($dimensions === false || $dimensions[0] < 1 || $dimensions[1] < 1) {
                    $validator->errors()->add('photo', 'La photo est illisible ou endommagée.');

                    return;
                }

                if (max($dimensions[0], $dimensions[1]) > self::MAX_SOURCE_DIMENSION) {
                    $validator->errors()->add(
                        'photo',
                        'La photo ne peut pas dépasser '.self::MAX_SOURCE_DIMENSION.' pixels de côté.',
                    );
                }
            },
        ];
    }

    /**
     * Fournit les messages de validation en français.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.required' => 'La photo est obligatoire.',
            'photo.uploaded' => 'L’envoi de la photo a échoué. Réessayez avec une image plus légère.',
            'photo.image' => 'Le fichier doit être une image.',
            'photo.mimes' => 'La photo doit être au format JPG, JPEG, PNG ou WEBP.',
            'photo.max' => 'La photo ne peut pas dépasser 2048 Ko.',
        ];
    }
}
