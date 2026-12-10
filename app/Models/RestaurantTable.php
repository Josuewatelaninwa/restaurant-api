<?php

namespace App\Models;

use Database\Factories\RestaurantTableFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Hidden(['qr_token'])]
class RestaurantTable extends Model
{
    /** @use HasFactory<RestaurantTableFactory> */
    use HasFactory;

    protected $fillable = ['numero', 'capacite', 'statut'];

    protected $casts = [
        'numero' => 'integer',
        'capacite' => 'integer',
    ];

    /**
     * Attribue un jeton de QR code à chaque table créée sans jeton.
     */
    protected static function booted(): void
    {
        static::creating(function (RestaurantTable $restaurantTable): void {
            $restaurantTable->qr_token ??= self::newQrToken();
        });
    }

    /**
     * Génère un jeton secret et imprévisible pour l'adresse du QR code d'une table.
     */
    public static function newQrToken(): string
    {
        return Str::random(40);
    }

    /**
     * Remplace le jeton du QR code : l'ancien QR code imprimé cesse de fonctionner.
     */
    public function regenerateQrToken(): void
    {
        $this->forceFill(['qr_token' => self::newQrToken()])->save();
    }

    /**
     * Retourne l'adresse publique ouverte par le QR code, construite à partir de APP_URL.
     */
    public function qrUrl(): string
    {
        return rtrim((string) config('app.url'), '/')
            .route('qr.show', ['table' => $this->qr_token], absolute: false);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function serviceCalls(): HasMany
    {
        return $this->hasMany(ServiceCall::class);
    }

    /**
     * Commandes passées depuis le QR code de la table, qu'elles soient sur place ou à emporter.
     */
    public function qrOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'qr_table_id');
    }

    /**
     * Réservations auxquelles le personnel a attribué cette table.
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}
