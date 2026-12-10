<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>{{ $restaurant['name'] }} — QR codes des tables</title>
    <style>
        @page { margin: 28px; }
        html, body { background-color: #ffffff; }
        body { color: #1f1f1f; font-family: "DejaVu Sans", sans-serif; font-size: 11px; }
        h1, h2 { margin: 0 0 6px; }
        p { margin: 4px 0; }
        .restaurant-header { border-bottom: 2px solid #F59E0B; margin-bottom: 10px; padding-bottom: 6px; }
        .restaurant-logo { height: 16mm; margin-bottom: 2px; }
        .restaurant-name { color: #101010; font-size: 16px; letter-spacing: 1px; margin: 0 0 2px; text-transform: uppercase; }
        .restaurant-contact { color: #555555; font-size: 9px; margin: 1px 0; }
        table.sheet { border-collapse: separate; border-spacing: 10px; width: 100%; }
        td.card { border: 1px dashed #999; padding: 12px; text-align: center; vertical-align: top; width: 50%; }
        .card h2 { font-size: 20px; }
        .card img { height: 160px; width: 160px; }
        .hint { font-size: 11px; margin-top: 6px; }
        .url { color: #777; font-size: 7px; }
        .page-break { page-break-after: always; }
    </style>
</head>
<body>
    @forelse (array_chunk($tables, 6) as $page)
        @include('pdf.partials.restaurant-header')
        <table class="sheet">
            @foreach (array_chunk($page, 2) as $row)
                <tr>
                    @foreach ($row as $table)
                        <td class="card">
                            <h2>Table {{ $table['numero'] }}</h2>
                            <img src="{{ $table['qr_code'] }}" alt="QR code de la table {{ $table['numero'] }}">
                            <p class="hint">Scannez pour voir le menu, commander ou appeler un serveur</p>
                            <p class="url">{{ $table['url'] }}</p>
                        </td>
                    @endforeach
                    @if (count($row) === 1)
                        <td></td>
                    @endif
                </tr>
            @endforeach
        </table>
        @if (! $loop->last)
            <div class="page-break"></div>
        @endif
    @empty
        @include('pdf.partials.restaurant-header')
        <p>Aucune table n’est enregistrée pour le moment.</p>
    @endforelse
</body>
</html>
