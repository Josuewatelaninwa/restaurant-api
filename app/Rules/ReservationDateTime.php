<?php

namespace App\Rules;

use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Contracts\Validation\ValidationRule;

class ReservationDateTime implements ValidationRule
{
    /**
     * Formats acceptés : heure locale du restaurant sans fuseau, ou ISO 8601 avec un fuseau.
     */
    private const FORMATS = [
        'Y-m-d H:i',
        'Y-m-d H:i:s',
        'Y-m-d\TH:i',
        'Y-m-d\TH:i:s',
        'Y-m-d\TH:i:s.u',
        'Y-m-d\TH:iP',
        'Y-m-d\TH:i:sP',
        'Y-m-d\TH:i:s.uP',
    ];

    /**
     * Vérifie que la date et l'heure sont lisibles, dans le futur et au plus tard le dernier jour autorisé.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $dateTime = self::parse($value);

        if ($dateTime === null) {
            $fail('La date et l’heure de la réservation sont invalides (format attendu : AAAA-MM-JJ HH:MM).');

            return;
        }

        if ($dateTime->lessThanOrEqualTo(now())) {
            $fail('La réservation doit être prévue dans le futur.');

            return;
        }

        $maxDaysAhead = (int) config('restaurant.reservation_max_days_ahead');

        if ($dateTime->greaterThan(now()->addDays($maxDaysAhead)->endOfDay())) {
            $fail("Une réservation ne peut pas être prévue plus de {$maxDaysAhead} jours à l’avance.");
        }
    }

    /**
     * Lit une date et une heure et la ramène à l'heure du restaurant (APP_TIMEZONE).
     *
     * Sans fuseau, la valeur est comprise comme l'heure du restaurant ; avec « Z » ou un
     * décalage comme « +01:00 », elle est convertie. Retourne null pour une valeur illisible
     * ou impossible, comme le 31 février ou 25 h.
     */
    public static function parse(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if (str_ends_with($value, 'Z')) {
            $value = substr($value, 0, -1).'+00:00';
        }

        $timezone = new DateTimeZone((string) config('app.timezone'));

        foreach (self::FORMATS as $format) {
            $dateTime = DateTimeImmutable::createFromFormat('!'.$format, $value, $timezone);
            $errors = DateTimeImmutable::getLastErrors();

            if ($dateTime === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
                continue;
            }

            return CarbonImmutable::instance($dateTime)->setTimezone($timezone);
        }

        return null;
    }
}
