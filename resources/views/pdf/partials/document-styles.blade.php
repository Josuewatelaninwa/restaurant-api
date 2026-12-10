{{-- Styles communs aux documents A4 (rapports et facture) : page blanche, en-tête centré, tableaux lisibles. --}}
<style>
    @page { margin: 14mm 14mm 24mm 14mm; }
    html, body { background-color: #ffffff; }
    body { color: #1f1f1f; font-family: "DejaVu Sans", sans-serif; font-size: 10px; line-height: 1.35; margin: 0; }
    p { margin: 3px 0; }
    h2 { border-bottom: 2px solid #F59E0B; color: #101010; font-size: 12px; margin: 14px 0 5px; padding-bottom: 3px; text-transform: uppercase; }

    .restaurant-header { border-bottom: 1px solid #d9d9d9; margin-bottom: 14px; padding-bottom: 10px; }
    .restaurant-logo { height: 20mm; margin-bottom: 3px; }
    .restaurant-name { color: #101010; font-size: 18px; letter-spacing: 1px; margin: 2px 0 3px; text-transform: uppercase; }
    .restaurant-contact { color: #555555; font-size: 9px; margin: 1px 0; }
    .document-title { color: #8A5A00; font-size: 15px; font-weight: bold; letter-spacing: 0.5px; margin: 10px 0 2px; text-transform: uppercase; }
    .document-period { color: #101010; font-size: 10px; margin: 2px 0; }
    .document-generated-at { color: #777777; font-size: 8px; margin: 2px 0 0; }

    table { border-collapse: collapse; margin-top: 4px; width: 100%; }
    thead { display: table-header-group; }
    tr { page-break-inside: avoid; }
    th { background-color: #f3f3f3; border-bottom: 1.5px solid #101010; color: #101010; font-size: 8.5px; font-weight: bold; padding: 4px 6px; text-align: left; text-transform: uppercase; }
    td { border-bottom: 1px solid #e4e4e4; padding: 4px 6px; vertical-align: top; }
    tbody tr:nth-child(even) td { background-color: #fafafa; }
    .amount { text-align: right; white-space: nowrap; }
    .empty { color: #777777; font-style: italic; text-align: center; }

    table.layout { margin: 0; }
    td.layout-cell { background-color: #ffffff; border: 0; padding: 0; vertical-align: top; width: 50%; }
    td.layout-left { padding-right: 8px; }
    td.layout-right { padding-left: 8px; }

    .metrics td { background-color: #ffffff; border: 1px solid #e4e4e4; padding: 7px 10px; width: 50%; }
    .metrics-3 td { width: 33.33%; }
    .metrics-4 td { width: 25%; }
    .metric-label { color: #555555; display: block; font-size: 8px; text-transform: uppercase; }
    .metric-value { color: #101010; display: block; font-size: 14px; font-weight: bold; margin-top: 2px; }
    .metric-note { color: #777777; display: block; font-size: 8px; margin-top: 1px; }

    .grand-total { border-top: 2px solid #101010; font-size: 13px; font-weight: bold; margin-top: 12px; padding-top: 8px; text-align: right; }
</style>
