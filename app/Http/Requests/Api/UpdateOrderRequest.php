<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderRequest extends FormRequest
{
    /**
     * Autorise la modification, dont l'accès est limité par les routes aux serveurs et administrateurs.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Valide la nouvelle liste complète d'articles de la commande.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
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
