<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Règles communes à une demande de réservation, depuis la page du QR code ou depuis l'API du personnel.
 */
trait ValidatesReservationDetails
{
    /**
     * Valide le nom, le téléphone (6 à 15 chiffres, espaces, +, tirets, points et parenthèses
     * acceptés), le nombre de personnes et la note facultative.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    protected function reservationDetailRules(): array
    {
        return [
            'nom_client' => ['required', 'string', 'max:100'],
            'telephone' => ['required', 'string', 'max:30', 'regex:/^(?=(?:\D*\d){6,15}\D*$)\+?[0-9 ().-]+$/'],
            'nombre_personnes' => ['required', 'integer', 'min:1', 'max:20'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Fournit les messages en français des règles communes.
     *
     * @return array<string, string>
     */
    protected function reservationDetailMessages(): array
    {
        return [
            'nom_client.required' => 'Indiquez le nom de la réservation.',
            'nom_client.string' => 'Le nom doit être une chaîne de caractères.',
            'nom_client.max' => 'Le nom ne peut pas dépasser 100 caractères.',
            'telephone.required' => 'Indiquez un numéro de téléphone pour que le restaurant puisse confirmer.',
            'telephone.string' => 'Le numéro de téléphone doit être une chaîne de caractères.',
            'telephone.max' => 'Le numéro de téléphone ne peut pas dépasser 30 caractères.',
            'telephone.regex' => 'Le numéro de téléphone est invalide.',
            'nombre_personnes.required' => 'Indiquez le nombre de personnes.',
            'nombre_personnes.integer' => 'Le nombre de personnes doit être un nombre entier.',
            'nombre_personnes.min' => 'La réservation doit concerner au moins 1 personne.',
            'nombre_personnes.max' => 'Une réservation ne peut pas dépasser 20 personnes.',
            'note.string' => 'La note doit être une chaîne de caractères.',
            'note.max' => 'La note ne peut pas dépasser 255 caractères.',
        ];
    }
}
