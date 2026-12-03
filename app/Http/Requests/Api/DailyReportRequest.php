<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class DailyReportRequest extends FormRequest
{
    /**
     * Autorise la consultation, dont l'accès est limité aux administrateurs par la route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Valide la date facultative du rapport journalier.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'date' => ['sometimes', 'date_format:Y-m-d'],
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
            'date.date_format' => 'La date doit respecter le format AAAA-MM-JJ.',
        ];
    }

    /**
     * Refuse une date postérieure à aujourd'hui dans le fuseau horaire de l'application.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('date')) {
                    return;
                }

                if ($this->reportDate()->greaterThan(now((string) config('app.timezone'))->startOfDay())) {
                    $validator->errors()->add('date', 'La date du rapport ne peut pas être dans le futur.');
                }
            },
        ];
    }

    /**
     * Retourne la date demandée ou aujourd'hui, au début de journée locale.
     */
    public function reportDate(): Carbon
    {
        $timezone = (string) config('app.timezone');
        $date = $this->input('date', now($timezone)->toDateString());

        return Carbon::parse($date, $timezone)->startOfDay();
    }
}
