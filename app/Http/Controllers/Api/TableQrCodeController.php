<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\RestaurantTableResource;
use App\Models\RestaurantTable;
use App\Services\PdfReportService;
use App\Services\TableQrCodeService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Response;

#[Group('Tables', 'Tables du restaurant et leur statut.', weight: 5)]
class TableQrCodeController extends Controller
{
    /**
     * Télécharge une feuille PDF prête à imprimer avec le QR code de chaque table.
     */
    public function index(PdfReportService $pdfReportService): Response
    {
        return $pdfReportService->tableQrCodes(
            RestaurantTable::query()->orderBy('numero')->get(),
        );
    }

    /**
     * Retourne l'image SVG du QR code d'une table.
     */
    public function show(RestaurantTable $table, TableQrCodeService $tableQrCodeService): Response
    {
        return response($tableQrCodeService->svg($table), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'inline; filename="qr-code-table-'.$table->numero.'.svg"',
        ]);
    }

    /**
     * Remplace le QR code d'une table : l'ancien QR code imprimé cesse immédiatement de fonctionner.
     */
    public function regenerate(RestaurantTable $table): RestaurantTableResource
    {
        $table->regenerateQrToken();

        return RestaurantTableResource::make($table);
    }
}
