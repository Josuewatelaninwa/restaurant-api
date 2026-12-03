<?php

namespace App\Models;

use Database\Factories\ServiceCallFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceCall extends Model
{
    /** @use HasFactory<ServiceCallFactory> */
    use HasFactory;

    protected $fillable = [
        'restaurant_table_id',
        'type',
        'statut',
        'traite_par_id',
        'traite_at',
    ];

    protected $casts = [
        'traite_at' => 'datetime',
    ];

    public function restaurantTable(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class);
    }

    public function traitePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traite_par_id');
    }
}
