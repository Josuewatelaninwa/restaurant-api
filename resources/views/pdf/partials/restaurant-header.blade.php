{{--
    En-tête commun à tous les PDF : logo centré, nom et coordonnées du restaurant.
    Paramètres facultatifs : $documentTitle, $documentPeriod et $generatedAt (date d'édition).
    Le logo est une image intégrée préparée par PdfReportService à partir de resources/brand.
--}}
<header class="restaurant-header" style="text-align: center;">
    @if (! empty($restaurant['logo']))
        <img class="restaurant-logo" src="{{ $restaurant['logo'] }}" alt="Logo {{ $restaurant['name'] }}">
    @endif
    <h1 class="restaurant-name">{{ $restaurant['name'] }}</h1>
    <p class="restaurant-contact">{{ $restaurant['address'] }}</p>
    <p class="restaurant-contact">Tél. : {{ $restaurant['phone'] }}</p>
    @if (! empty($documentTitle))
        <p class="document-title">{{ $documentTitle }}</p>
    @endif
    @if (! empty($documentPeriod))
        <p class="document-period">{{ $documentPeriod }}</p>
    @endif
    @if (! empty($generatedAt))
        <p class="document-generated-at">Édité le {{ $generatedAt }}</p>
    @endif
</header>
