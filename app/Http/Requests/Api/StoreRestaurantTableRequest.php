<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRestaurantTableRequest extends FormRequest
{
    /**
     * Autorise la création, dont l'accès est limité aux administrateurs par les routes.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Définit les règles de validation d'une nouvelle table.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'numero' => ['required', 'integer', 'min:1', Rule::unique('restaurant_tables', 'numero')],
            'capacite' => ['required', 'integer', 'min:1', 'max:50'],
            'statut' => ['sometimes', 'string', Rule::in(['libre', 'occupee'])],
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
            'numero.required' => 'Le numéro de table est obligatoire.',
            'numero.integer' => 'Le numéro de table doit être un entier.',
            'numero.min' => 'Le numéro de table doit être positif.',
            'numero.unique' => 'Ce numéro de table est déjà utilisé.',
            'capacite.required' => 'La capacité est obligatoire.',
            'capacite.integer' => 'La capacité doit être un entier.',
            'capacite.min' => 'La capacité doit être au moins égale à 1.',
            'capacite.max' => 'La capacité ne peut pas dépasser 50.',
            'statut.string' => 'Le statut de la table doit être une chaîne de caractères.',
            'statut.in' => 'Le statut doit être libre ou occupée.',
        ];
    }
}
