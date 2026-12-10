<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesReservationDetails;
use App\Models\RestaurantTable;
use App\Rules\ReservationDateTime;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreTableReservationRequest extends FormRequest
{
    use ValidatesReservationDetails;

    /**
     * Range les erreurs à part, pour les afficher dans le formulaire de réservation de la page.
     *
     * @var string
     */
    protected $errorBag = 'reservation';

    /**
     * Autorise toute personne disposant du QR code de la table : la page est publique.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Assemble la date et l'heure choisies dans le formulaire en une seule valeur à vérifier.
     */
    protected function prepareForValidation(): void
    {
        $date = $this->input('date');
        $time = $this->input('heure');

        $this->merge([
            'date_heure' => is_string($date) && is_string($time) && $date !== '' && $time !== ''
                ? trim($date).' '.trim($time)
                : null,
        ]);
    }

    /**
     * Valide la demande envoyée depuis la page du QR code.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            ...$this->reservationDetailRules(),
            'date' => ['required', 'date_format:Y-m-d'],
            'heure' => ['required', 'date_format:H:i'],
            'date_heure' => ['nullable', new ReservationDateTime],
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
     * Renvoie le client sur le formulaire de réservation de la page en cas d'erreur.
     */
    protected function getRedirectUrl(): string
    {
        /** @var RestaurantTable $table */
        $table = $this->route('table');

        return route('qr.show', ['table' => $table->qr_token]).'#reservation';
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
            'nom_client.required' => 'Indiquez votre nom.',
            'date.required' => 'Choisissez la date de la réservation.',
            'date.date_format' => 'La date de la réservation est invalide.',
            'heure.required' => 'Choisissez l’heure de la réservation.',
            'heure.date_format' => 'L’heure de la réservation est invalide.',
        ];
    }
}
