<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected $fillable = [
        'type',
        'restaurant_table_id',
        'qr_table_id',
        'user_id',
        'nom_client',
        'statut',
        'origine',
        'total',
        'validated_at',
    ];

    protected $casts = [
        'total' => 'decimal:2',
        'statut' => OrderStatus::class,
        'validated_at' => 'datetime',
        'preparation_started_at' => 'datetime',
        'ready_at' => 'datetime',
        'served_at' => 'datetime',
    ];

    public function restaurantTable(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class);
    }

    /**
     * Table dont le QR code a servi à passer la commande, y compris pour une commande à emporter.
     */
    public function qrTable(): BelongsTo
    {
        return $this->belongsTo(RestaurantTable::class, 'qr_table_id');
    }

    /**
     * Garde les commandes servies à cette table ou passées depuis son QR code.
     */
    #[Scope]
    protected function linkedToTable(Builder $query, RestaurantTable $table): void
    {
        $query->where(function (Builder $query) use ($table): void {
            $query->where('restaurant_table_id', $table->getKey())
                ->orWhere('qr_table_id', $table->getKey());
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Facture émise pour cette commande payée, si elle a déjà été générée.
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }
}
