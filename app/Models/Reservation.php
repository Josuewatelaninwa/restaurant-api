<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use Carbon\CarbonInterface;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory;

    protected $fillable = [
        'nom_client',
        'telephone',
        'date_heure',
        'nombre_personnes',
        'note',
        'restaurant_table_id',
        'statut',
        'origine',
    ];

    protected $casts = [
        'date_heure' => 'datetime',
        'nombre_personnes' => 'integer',
        'statut' => ReservationStatus::class,
    ];

    public function restaurantTable(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class);
    }

    /**
     * Retourne l'heure à laquelle la réservation libère sa table, selon la durée configurée.
     */
    public function endsAt(): CarbonInterface
    {
        return $this->date_heure->copy()->addMinutes((int) config('restaurant.reservation_duration_minutes'));
    }
}
