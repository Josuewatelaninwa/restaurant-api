<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMenuItemRequest extends FormRequest
{
    /**
     * Autorise la modification d'un plat, protégée par le middleware de rôle.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Valide uniquement les champs présents afin de permettre les mises à jour partielles.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['sometimes', 'required', 'integer', 'exists:categories,id'],
            'nom' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'prix' => ['sometimes', 'required', 'numeric', 'min:0', 'max:99999999.99'],
            'disponible' => ['sometimes', 'boolean'],
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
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
            'category_id.required' => 'La catégorie est obligatoire.',
            'category_id.integer' => 'La catégorie sélectionnée est invalide.',
            'category_id.exists' => 'La catégorie sélectionnée n’existe pas.',
            'nom.required' => 'Le nom du plat est obligatoire.',
            'nom.string' => 'Le nom du plat doit être une chaîne de caractères.',
            'nom.max' => 'Le nom du plat ne peut pas dépasser 150 caractères.',
            'description.string' => 'La description doit être une chaîne de caractères.',
            'description.max' => 'La description ne peut pas dépasser 1000 caractères.',
            'prix.required' => 'Le prix est obligatoire.',
            'prix.numeric' => 'Le prix doit être un nombre.',
            'prix.min' => 'Le prix ne peut pas être négatif.',
            'prix.max' => 'Le prix ne peut pas dépasser 99999999,99.',
            'disponible.boolean' => 'La disponibilité doit être un booléen.',
            'image.image' => 'Le fichier doit être une image.',
            'image.mimes' => 'L’image doit être au format JPG, JPEG, PNG ou WEBP.',
            'image.max' => 'L’image ne peut pas dépasser 2048 Ko.',
        ];
    }
}
