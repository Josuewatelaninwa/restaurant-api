<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class UpdateTableCartRequest extends FormRequest
{
    public const MAX_QUANTITY = 20;

    /**
     * Autorise toute personne disposant du QR code de la table : la page est publique.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Définit les règles du panier envoyé par les boutons + et − lorsque JavaScript est désactivé.
     *
     * @return array<string, array<int, string|ValidationRule|In>>
     */
    public function rules(): array
    {
        return [
            'quantites' => ['nullable', 'array', 'max:100'],
            'quantites.*' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_QUANTITY],
            'nom_client' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'string', Rule::in(['sur_place', 'emporter'])],
            'ajuster' => ['nullable', 'string', 'regex:/^\d+:(plus|moins)$/'],
        ];
    }

    /**
     * Retourne les quantités du panier après l'appui sur + ou −, entre 0 et 20,
     * sans les plats revenus à zéro.
     *
     * @return array<int, int>
     */
    public function adjustedQuantities(): array
    {
        $quantities = [];

        foreach ((array) $this->validated('quantites', []) as $menuItemId => $quantity) {
            if (ctype_digit((string) $menuItemId)) {
                $quantities[(int) $menuItemId] = (int) $quantity;
            }
        }

        $menuItemId = $this->adjustedMenuItemId();

        if ($menuItemId !== null) {
            $step = str_ends_with((string) $this->validated('ajuster'), ':plus') ? 1 : -1;
            $quantities[$menuItemId] = min(
                self::MAX_QUANTITY,
                max(0, ($quantities[$menuItemId] ?? 0) + $step),
            );
        }

        return array_filter($quantities, fn (int $quantity): bool => $quantity > 0);
    }

    /**
     * Retourne l'identifiant du plat dont la quantité vient d'être modifiée, s'il y en a un.
     */
    public function adjustedMenuItemId(): ?int
    {
        $adjustment = $this->validated('ajuster');

        if (! is_string($adjustment) || $adjustment === '') {
            return null;
        }

        return (int) strstr($adjustment, ':', true);
    }

    /**
     * Fournit les messages de validation en français.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'quantites.array' => 'Les quantités envoyées sont invalides.',
            'quantites.max' => 'Votre commande contient trop de plats différents.',
            'quantites.*.integer' => 'Chaque quantité doit être un nombre entier.',
            'quantites.*.min' => 'Une quantité ne peut pas être négative.',
            'quantites.*.max' => 'Vous pouvez commander au maximum 20 fois le même plat.',
            'nom_client.string' => 'Le nom doit être une chaîne de caractères.',
            'nom_client.max' => 'Le nom ne peut pas dépasser 100 caractères.',
            'type.string' => 'Le type de commande est invalide.',
            'type.in' => 'Le type de commande doit être « sur place » ou « à emporter ».',
            'ajuster.string' => 'Le changement de quantité demandé est invalide.',
            'ajuster.regex' => 'Le changement de quantité demandé est invalide.',
        ];
    }
}
