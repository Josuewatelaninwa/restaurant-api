<?php

namespace App\Http\Requests\Api;

use App\Enums\OrderStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderStatusRequest extends FormRequest
{
    /**
     * Autorise la demande de transition, dont les droits sont vérifiés par le service.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Vérifie que le statut cible appartient à l'enum des commandes.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'statut' => ['required', Rule::enum(OrderStatus::class)],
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
            'statut.required' => 'Le statut est obligatoire.',
            'statut.enum' => 'Le statut demandé est invalide.',
        ];
    }
}
