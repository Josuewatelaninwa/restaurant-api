<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Concerns\ValidatesReservationDetails;
use App\Rules\ReservationDateTime;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreReservationRequest extends FormRequest
{
    use ValidatesReservationDetails;

    /**
     * Autorise la création, dont l'accès est limité par les routes aux serveurs et administrateurs.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Valide la réservation saisie par le personnel ; la table est facultative.
     *
     * date_heure : « AAAA-MM-JJ HH:MM » à l'heure du restaurant, ou ISO 8601 avec un fuseau.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            ...$this->reservationDetailRules(),
            'date_heure' => ['required', 'string', new ReservationDateTime],
            'restaurant_table_id' => ['nullable', 'integer', 'exists:restaurant_tables,id'],
        ];
    }

    /**
     * Retourne la date et l'heure validées, à l'heure du restaurant.
     */
    public function reservationDateTime(): CarbonImmutable
    {
        return ReservationDateTime::parse($this->validated('date_heure'));
    }

    /**
     * Fournit les messages de validation en français.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->reservationDetailMessages(),
            'date_heure.required' => 'La date et l’heure de la réservation sont obligatoires.',
            'date_heure.string' => 'La date et l’heure de la réservation sont invalides.',
            'restaurant_table_id.integer' => 'La table sélectionnée est invalide.',
            'restaurant_table_id.exists' => 'La table sélectionnée n’existe pas.',
        ];
    }
}
