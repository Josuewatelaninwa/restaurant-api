<?php

namespace App\Http\Requests\Api;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StatsRequest extends FormRequest
{
    /**
     * Autorise la consultation, dont l'accès est limité aux administrateurs par la route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Valide la période et la limite du classement.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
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
            'limit.integer' => 'La limite doit être un nombre entier.',
            'limit.min' => 'La limite doit être au moins égale à 1.',
            'limit.max' => 'La limite ne peut pas dépasser 50.',
        ];
    }

    /**
     * Vérifie les bornes effectives et la durée maximale de la période.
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
                $dateTo = $this->dateTo()->startOfDay();

                if ($dateFrom->greaterThan($dateTo)) {
                    $validator->errors()->add(
                        'date_to',
                        'La date de fin doit être postérieure ou égale à la date de début.',
                    );

                    return;
                }

                if ($dateFrom->diff($dateTo)->days + 1 > 366) {
                    $validator->errors()->add(
                        'date_to',
                        'La période ne peut pas dépasser 366 jours.',
                    );
                }
            },
        ];
    }

    /**
     * Retourne le début de la période dans le fuseau horaire de l'application.
     */
    public function dateFrom(): CarbonImmutable
    {
        return $this->effectiveDate('date_from')->startOfDay();
    }

    /**
     * Retourne la fin de la période dans le fuseau horaire de l'application.
     */
    public function dateTo(): CarbonImmutable
    {
        return $this->effectiveDate('date_to')->endOfDay();
    }

    /**
     * Retourne la limite validée du classement, ou sa valeur par défaut.
     */
    public function limit(): int
    {
        $validated = $this->validated();

        return (int) ($validated['limit'] ?? 10);
    }

    /**
     * Construit une date effective à partir de l'entrée ou du jour courant.
     */
    private function effectiveDate(string $key): CarbonImmutable
    {
        $timezone = (string) config('app.timezone');
        $value = $this->input($key, now($timezone)->toDateString());

        return CarbonImmutable::parse($value, $timezone);
    }
}
