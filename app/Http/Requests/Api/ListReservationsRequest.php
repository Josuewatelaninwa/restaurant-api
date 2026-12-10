<?php

namespace App\Http\Requests\Api;

use App\Enums\ReservationStatus;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ListReservationsRequest extends FormRequest
{
    /**
     * Autorise la consultation, dont l'accès est limité par les routes aux serveurs et administrateurs.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Valide les filtres : jour (heure du restaurant), statuts séparés par des virgules et taille de page.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'statut' => ['sometimes', 'string'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * Vérifie que chaque statut demandé existe.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('statut')) {
                    return;
                }

                foreach ($this->statuses() ?? [] as $status) {
                    if (ReservationStatus::tryFrom($status) === null) {
                        $validator->errors()->add('statut', 'Une ou plusieurs valeurs du filtre de statut sont invalides.');

                        return;
                    }
                }
            },
        ];
    }

    /**
     * Retourne les statuts demandés, ou null si le filtre est absent.
     *
     * @return list<string>|null
     */
    public function statuses(): ?array
    {
        $status = $this->query('statut');

        if (! is_string($status)) {
            return null;
        }

        return array_values(array_unique(array_map('trim', explode(',', $status))));
    }

    /**
     * Fournit les messages de validation en français.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.date_format' => 'La date doit respecter le format AAAA-MM-JJ.',
            'statut.string' => 'Le filtre de statut doit être une chaîne de caractères.',
            'per_page.integer' => 'Le nombre de résultats par page doit être un entier.',
            'per_page.min' => 'Le nombre de résultats par page doit être au moins égal à 1.',
        ];
    }
}
