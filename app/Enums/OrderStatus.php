<?php

namespace App\Enums;

enum OrderStatus: string
{
    case AValider = 'a_valider';
    case EnAttente = 'en_attente';
    case EnPreparation = 'en_preparation';
    case Prete = 'prete';
    case Servie = 'servie';
    case Payee = 'payee';
    case Annulee = 'annulee';

    /**
     * Indique si une transition de statut est définie.
     */
    public function canTransitionTo(self $next): bool
    {
        return $this->allowedRolesToTransitionTo($next) !== [];
    }

    /**
     * Retourne les rôles autorisés pour la transition demandée.
     *
     * @return list<string>
     */
    public function allowedRolesToTransitionTo(self $next): array
    {
        return match ($this) {
            self::AValider => match ($next) {
                self::EnAttente, self::Annulee => ['serveur', 'admin'],
                default => [],
            },
            self::EnAttente => match ($next) {
                self::EnPreparation => ['cuisinier', 'admin'],
                self::Annulee => ['serveur', 'admin'],
                default => [],
            },
            self::EnPreparation => match ($next) {
                self::Prete => ['cuisinier', 'admin'],
                self::Annulee => ['admin'],
                default => [],
            },
            self::Prete => match ($next) {
                self::Servie => ['serveur', 'admin'],
                self::Annulee => ['admin'],
                default => [],
            },
            self::Servie => $next === self::Annulee ? ['admin'] : [],
            self::Payee, self::Annulee => [],
        };
    }

    /**
     * Retourne le libellé du statut affiché au client sur la page de sa table.
     */
    public function label(): string
    {
        return match ($this) {
            self::AValider => 'En attente de confirmation par un serveur',
            self::EnAttente => 'Confirmée, bientôt en cuisine',
            self::EnPreparation => 'En préparation',
            self::Prete => 'Prête',
            self::Servie => 'Servie',
            self::Payee => 'Payée',
            self::Annulee => 'Annulée',
        };
    }
}
