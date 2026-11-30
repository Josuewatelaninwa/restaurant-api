<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRestaurantTableRequest extends FormRequest
{
    /**
     * Autorise la modification, dont l'accès est limité aux administrateurs par les routes.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Valide les champs présents et ignore cette table dans la règle d'unicité.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'numero' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
                Rule::unique('restaurant_tables', 'numero')->ignore($this->route('table')),
            ],
            'capacite' => ['sometimes', 'required', 'integer', 'min:1', 'max:50'],
            'statut' => ['sometimes', 'required', 'string', Rule::in(['libre', 'occupee'])],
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
            'statut.required' => 'Le statut de la table est obligatoire.',
            'statut.string' => 'Le statut de la table doit être une chaîne de caractères.',
            'statut.in' => 'Le statut doit être libre ou occupée.',
        ];
    }
}
