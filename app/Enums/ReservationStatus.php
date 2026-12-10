<?php

namespace App\Enums;

enum ReservationStatus: string
{
    case Demandee = 'demandee';
    case Confirmee = 'confirmee';
    case Annulee = 'annulee';
    case Honoree = 'honoree';

    /**
     * Indique si la réservation peut passer à ce statut : une demande se confirme ou s'annule,
     * une réservation confirmée est honorée ou annulée, et les statuts finaux ne changent plus.
     */
    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Demandee => in_array($next, [self::Confirmee, self::Annulee], true),
            self::Confirmee => in_array($next, [self::Honoree, self::Annulee], true),
            self::Annulee, self::Honoree => false,
        };
    }

    /**
     * Indique si une réservation dans ce statut bloque sa table sur son créneau.
     */
    public function holdsTable(): bool
    {
        return in_array($this, [self::Confirmee, self::Honoree], true);
    }

    /**
     * Retourne le libellé du statut, utilisé dans les messages d'erreur.
     */
    public function label(): string
    {
        return match ($this) {
            self::Demandee => 'demandée',
            self::Confirmee => 'confirmée',
            self::Annulee => 'annulée',
            self::Honoree => 'honorée',
        };
    }
}
