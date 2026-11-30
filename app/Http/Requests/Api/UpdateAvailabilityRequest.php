<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAvailabilityRequest extends FormRequest
{
    /**
     * Autorise la mise à jour de la disponibilité, protégée par le middleware de rôle.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Exige une valeur booléenne pour la disponibilité.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'disponible' => ['required', 'boolean'],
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
            'disponible.required' => 'La disponibilité est obligatoire.',
            'disponible.boolean' => 'La disponibilité doit être un booléen.',
        ];
    }
}
