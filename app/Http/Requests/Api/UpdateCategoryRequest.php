<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    /**
     * Autorise la modification d'une catégorie, protégée par le middleware de rôle.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Définit les règles en ignorant la catégorie modifiée dans l'unicité.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'nom' => [
                'required',
                'string',
                'max:100',
                Rule::unique('categories', 'nom')->ignore($this->route('category')),
            ],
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
            'nom.required' => 'Le nom de la catégorie est obligatoire.',
            'nom.string' => 'Le nom de la catégorie doit être une chaîne de caractères.',
            'nom.max' => 'Le nom de la catégorie ne peut pas dépasser 100 caractères.',
            'nom.unique' => 'Ce nom de catégorie est déjà utilisé.',
        ];
    }
}
