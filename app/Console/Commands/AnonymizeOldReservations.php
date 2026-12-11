<?php

namespace App\Console\Commands;

use App\Models\Reservation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('reservations:anonymize')]
#[Description('Efface le nom et le téléphone des clients sur les réservations de plus de 12 mois.')]
class AnonymizeOldReservations extends Command
{
    /**
     * Durée de conservation du nom et du téléphone, en mois après la date de la réservation.
     */
    public const RETENTION_MONTHS = 12;

    /**
     * Nom enregistré à la place de celui du client.
     */
    public const ANONYMIZED_NAME = 'Client anonymisé';

    /**
     * Téléphone enregistré à la place de celui du client.
     */
    public const ANONYMIZED_PHONE = 'Anonymisé';

    /**
     * Remplace le nom et le téléphone des réservations passées depuis plus de 12 mois.
     *
     * Une seule requête UPDATE : aucun modèle n'est chargé en mémoire et aucun événement temps réel
     * n'est diffusé. Les réservations déjà anonymisées sont ignorées, la commande peut donc être relancée.
     * Le statut, la date, la table et le nombre de personnes restent pour les statistiques.
     */
    public function handle(): int
    {
        $anonymizedCount = Reservation::query()
            ->where('date_heure', '<', now()->subMonths(self::RETENTION_MONTHS))
            ->where(function (Builder $query): void {
                $query->where('nom_client', '!=', self::ANONYMIZED_NAME)
                    ->orWhere('telephone', '!=', self::ANONYMIZED_PHONE);
            })
            ->update([
                'nom_client' => self::ANONYMIZED_NAME,
                'telephone' => self::ANONYMIZED_PHONE,
            ]);

        $this->info($anonymizedCount === 0
            ? 'Aucune réservation à anonymiser.'
            : $anonymizedCount.' réservation(s) anonymisée(s).');

        return self::SUCCESS;
    }
}
