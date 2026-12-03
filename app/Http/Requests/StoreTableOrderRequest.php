<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreTableOrderRequest extends FormRequest
{
    /**
     * Autorise toute personne disposant du QR code de la table : la page est publique.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Définit les règles des quantités choisies, indexées par identifiant de plat.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'quantites' => ['required', 'array', 'max:100'],
            'quantites.*' => ['nullable', 'integer', 'min:0', 'max:20'],
            'nom_client' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Vérifie que les identifiants de plats sont valides et qu'au moins un plat est commandé.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                foreach (array_keys((array) $this->input('quantites', [])) as $menuItemId) {
                    if (! ctype_digit((string) $menuItemId)) {
                        $validator->errors()->add('quantites', 'Un des plats choisis est invalide.');

                        return;
                    }
                }

                if ($this->orderItems() === []) {
                    $validator->errors()->add('quantites', 'Choisissez au moins un plat avant d’envoyer votre commande.');
                }
            },
        ];
    }

    /**
     * Retourne les plats choisis avec une quantité strictement positive.
     *
     * @return array<int, array{menu_item_id: int, quantite: int}>
     */
    public function orderItems(): array
    {
        $items = [];

        foreach ((array) $this->input('quantites', []) as $menuItemId => $quantity) {
            if ((int) $quantity > 0) {
                $items[] = [
                    'menu_item_id' => (int) $menuItemId,
                    'quantite' => (int) $quantity,
                ];
            }
        }

        return $items;
    }

    /**
     * Fournit les messages de validation en français.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'quantites.required' => 'Choisissez au moins un plat avant d’envoyer votre commande.',
            'quantites.array' => 'Les quantités envoyées sont invalides.',
            'quantites.max' => 'Votre commande contient trop de plats différents.',
            'quantites.*.integer' => 'Chaque quantité doit être un nombre entier.',
            'quantites.*.min' => 'Une quantité ne peut pas être négative.',
            'quantites.*.max' => 'Vous pouvez commander au maximum 20 fois le même plat.',
            'nom_client.string' => 'Le prénom doit être une chaîne de caractères.',
            'nom_client.max' => 'Le prénom ne peut pas dépasser 100 caractères.',
        ];
    }
}
