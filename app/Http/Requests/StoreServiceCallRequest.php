<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServiceCallRequest extends FormRequest
{
    /**
     * Autorise toute personne disposant du QR code de la table : la page est publique.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Vérifie que l'appel concerne un serveur ou l'addition.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(['serveur', 'addition'])],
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
            'type.required' => 'Le type d’appel est obligatoire.',
            'type.string' => 'Le type d’appel doit être une chaîne de caractères.',
            'type.in' => 'Le type d’appel doit être « serveur » ou « addition ».',
        ];
    }
}
