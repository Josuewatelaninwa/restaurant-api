<?php

namespace App\Services;

use App\Models\RestaurantTable;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class TableQrCodeService
{
    /**
     * Dessine en SVG le QR code qui ouvre la page de commande de la table.
     */
    public function svg(RestaurantTable $table, int $size = 280): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($table->qrUrl());
    }
}
