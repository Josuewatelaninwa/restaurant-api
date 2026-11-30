<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    /**
     * Autorise la création, dont l'accès est limité par les routes aux serveurs et administrateurs.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Valide le type de commande, sa destination et ses articles.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['sur_place', 'emporter'])],
            'restaurant_table_id' => [
                Rule::requiredIf($this->input('type') === 'sur_place'),
                Rule::prohibitedIf($this->input('type') === 'emporter'),
                'nullable',
                'integer',
                'exists:restaurant_tables,id',
            ],
            'nom_client' => [
                Rule::requiredIf($this->input('type') === 'emporter'),
                'nullable',
                'string',
                'max:100',
            ],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.menu_item_id' => ['required', 'integer', 'distinct', 'exists:menu_items,id'],
            'items.*.quantite' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.note' => ['nullable', 'string', 'max:255'],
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
            'type.required' => 'Le type de commande est obligatoire.',
            'type.in' => 'Le type doit être sur place ou à emporter.',
            'restaurant_table_id.required' => 'La table est obligatoire pour une commande sur place.',
            'restaurant_table_id.prohibited' => 'Une commande à emporter ne peut pas être associée à une table.',
            'restaurant_table_id.integer' => 'La table sélectionnée est invalide.',
            'restaurant_table_id.exists' => 'La table sélectionnée n’existe pas.',
            'nom_client.required' => 'Le nom du client est obligatoire pour une commande à emporter.',
            'nom_client.string' => 'Le nom du client doit être une chaîne de caractères.',
            'nom_client.max' => 'Le nom du client ne peut pas dépasser 100 caractères.',
            'items.required' => 'La commande doit contenir au moins un article.',
            'items.array' => 'Les articles de la commande doivent être fournis sous forme de liste.',
            'items.min' => 'La commande doit contenir au moins un article.',
            'items.max' => 'La commande ne peut pas contenir plus de 50 articles.',
            'items.*.menu_item_id.required' => 'Le plat est obligatoire pour chaque article.',
            'items.*.menu_item_id.integer' => 'Le plat sélectionné est invalide.',
            'items.*.menu_item_id.distinct' => 'Un même plat ne peut apparaître qu’une seule fois dans la commande.',
            'items.*.menu_item_id.exists' => 'Le plat sélectionné n’existe pas.',
            'items.*.quantite.required' => 'La quantité est obligatoire pour chaque article.',
            'items.*.quantite.integer' => 'La quantité doit être un nombre entier.',
            'items.*.quantite.min' => 'La quantité doit être au moins égale à 1.',
            'items.*.quantite.max' => 'La quantité ne peut pas dépasser 50.',
            'items.*.note.string' => 'La note doit être une chaîne de caractères.',
            'items.*.note.max' => 'La note ne peut pas dépasser 255 caractères.',
        ];
    }
}
