<?php

namespace App\Models;

use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Facture d'une commande payée : son numéro et sa copie figée sont enregistrés à la première génération.
 *
 * Une facture émise ne peut plus être modifiée ni supprimée, même par l'administrateur.
 * Seule exception : une facture émise avant la copie figée reçoit cette copie une seule fois.
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    protected $fillable = [
        'order_id',
        'numero',
        'issued_at',
        'contenu',
    ];

    protected $casts = [
        'issued_at' => 'datetime',
        'contenu' => 'array',
    ];

    /**
     * Refuse toute modification ou suppression d'une facture émise.
     */
    protected static function booted(): void
    {
        static::updating(function (Invoice $invoice): void {
            $isFreezingAnOlderInvoice = $invoice->getOriginal('contenu') === null
                && array_keys($invoice->getDirty()) === ['contenu'];

            if (! $isFreezingAnOlderInvoice) {
                throw new LogicException('La facture '.$invoice->numero.' est émise : elle ne peut plus être modifiée.');
            }
        });

        static::deleting(function (Invoice $invoice): void {
            throw new LogicException('La facture '.$invoice->numero.' est émise : elle ne peut pas être supprimée.');
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
