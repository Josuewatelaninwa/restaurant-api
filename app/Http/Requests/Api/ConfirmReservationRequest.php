<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmReservationRequest extends FormRequest
{
    /**
     * Autorise la confirmation, dont l'accès est limité par les routes aux serveurs et administrateurs.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Exige la table attribuée à la réservation.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'restaurant_table_id' => ['required', 'integer', 'exists:restaurant_tables,id'],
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
            'restaurant_table_id.required' => 'Choisissez la table attribuée à la réservation.',
            'restaurant_table_id.integer' => 'La table sélectionnée est invalide.',
            'restaurant_table_id.exists' => 'La table sélectionnée n’existe pas.',
        ];
    }
}
