<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class CashReportRequest extends FormRequest
{
    /**
     * Autorise la consultation, dont l'accès est limité aux caissiers et administrateurs par la route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Valide les dates facultatives de la période de caisse.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d'],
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
            'date_from.date_format' => 'La date de début doit respecter le format AAAA-MM-JJ.',
            'date_to.date_format' => 'La date de fin doit respecter le format AAAA-MM-JJ.',
        ];
    }

    /**
     * Vérifie l'ordre des dates et la limite de 93 jours inclus.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['date_from', 'date_to'])) {
                    return;
                }

                $dateFrom = $this->dateFrom();
                $dateTo = $this->dateTo();

                if ($dateFrom->greaterThan($dateTo)) {
                    $validator->errors()->add(
                        'date_to',
                        'La date de fin doit être postérieure ou égale à la date de début.',
                    );

                    return;
                }

                if ($dateFrom->diff($dateTo)->days + 1 > 93) {
                    $validator->errors()->add('date_to', 'La période ne peut pas dépasser 93 jours.');
                }
            },
        ];
    }

    /**
     * Retourne le début de la période ou aujourd'hui, au début de journée locale.
     */
    public function dateFrom(): Carbon
    {
        return $this->effectiveDate('date_from')->startOfDay();
    }

    /**
     * Retourne la fin de la période ou aujourd'hui, au début de journée locale.
     */
    public function dateTo(): Carbon
    {
        return $this->effectiveDate('date_to')->startOfDay();
    }

    /**
     * Construit une date effective à partir de l'entrée ou du jour courant.
     */
    private function effectiveDate(string $key): Carbon
    {
        $timezone = (string) config('app.timezone');
        $date = $this->input($key, now($timezone)->toDateString());

        return Carbon::parse($date, $timezone);
    }
}
