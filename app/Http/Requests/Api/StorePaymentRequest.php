<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentRequest extends FormRequest
{
    /**
     * Autorise la création, dont l'accès est limité aux caissiers et administrateurs par la route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Valide le mode, le montant et l'éventuel montant reçu en espèces.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'mode' => ['required', 'string', Rule::in(['especes', 'carte', 'mobile_money'])],
            'montant' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999.99'],
            'montant_recu' => [
                'sometimes',
                'nullable',
                Rule::prohibitedIf($this->input('mode') !== 'especes'),
                'numeric',
                'decimal:0,2',
                'max:99999999.99',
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
            'mode.required' => 'Le mode de paiement est obligatoire.',
            'mode.string' => 'Le mode de paiement doit être une chaîne de caractères.',
            'mode.in' => 'Le mode doit être espèces, carte ou paiement mobile.',
            'montant.required' => 'Le montant du paiement est obligatoire.',
            'montant.numeric' => 'Le montant doit être numérique.',
            'montant.decimal' => 'Le montant ne peut pas comporter plus de deux décimales.',
            'montant.gt' => 'Le montant doit être strictement supérieur à zéro.',
            'montant.max' => 'Le montant ne peut pas dépasser 99 999 999,99.',
            'montant_recu.prohibited' => 'Le montant reçu est autorisé uniquement pour un paiement en espèces.',
            'montant_recu.numeric' => 'Le montant reçu doit être numérique.',
            'montant_recu.decimal' => 'Le montant reçu ne peut pas comporter plus de deux décimales.',
            'montant_recu.max' => 'Le montant reçu ne peut pas dépasser 99 999 999,99.',
        ];
    }
}
