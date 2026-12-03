<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Table {{ $table->numero }} · {{ config('restaurant.name') }}</title>
    <style>
        :root {
            --background: #faf7f2;
            --surface: #ffffff;
            --text: #1f1b16;
            --muted: #6b6259;
            --accent: #b4441c;
            --accent-text: #ffffff;
            --border: #e8e1d8;
            --success-background: #e9f6ec;
            --success-text: #1d6b33;
            --error-background: #fdecea;
            --error-text: #a12a1f;
        }

        @media (prefers-color-scheme: dark) {
            :root {
                --background: #171412;
                --surface: #221e1b;
                --text: #f3ede6;
                --muted: #b3a89c;
                --accent: #e0703f;
                --accent-text: #1a0f08;
                --border: #3a332d;
                --success-background: #173322;
                --success-text: #8fd6a4;
                --error-background: #3b1a17;
                --error-text: #f1a59c;
            }
        }

        * { box-sizing: border-box; }
        body { margin: 0; background: var(--background); color: var(--text); font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; line-height: 1.45; }
        header, main { max-width: 640px; margin: 0 auto; padding: 0 16px; }
        header { padding-top: 24px; }
        main { padding-bottom: 120px; }
        .restaurant { margin: 0; color: var(--muted); }
        h1 { margin: 2px 0 12px; font-size: 1.8rem; }
        h2 { margin: 0 0 8px; font-size: 1.15rem; }
        h3 { margin: 0; font-size: 1rem; }
        .alert { margin: 12px 0; padding: 12px 14px; border-radius: 12px; }
        .alert ul { margin: 0; padding-left: 18px; }
        .success { background: var(--success-background); color: var(--success-text); }
        .error { background: var(--error-background); color: var(--error-text); }
        .actions { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        button { width: 100%; padding: 12px 14px; border: 0; border-radius: 12px; font: inherit; cursor: pointer; }
        .secondary { background: var(--surface); color: var(--text); border: 1px solid var(--border); font-weight: 600; }
        .primary { width: auto; background: var(--accent); color: var(--accent-text); font-weight: 700; }
        .notice { margin: 8px 0 0; color: var(--muted); font-size: .9rem; }
        .card { margin: 16px 0; padding: 14px 16px; background: var(--surface); border: 1px solid var(--border); border-radius: 16px; }
        .line { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 0; border-top: 1px solid var(--border); }
        .card h2 + .line { border-top: 0; }
        .line p { margin: 2px 0 0; color: var(--muted); font-size: .9rem; }
        .price { font-weight: 600; white-space: nowrap; }
        .status { display: inline-block; margin-top: 4px; color: var(--accent); font-size: .85rem; font-weight: 600; }
        .quantity input { width: 64px; padding: 8px; border: 1px solid var(--border); border-radius: 10px; background: var(--background); color: var(--text); font: inherit; text-align: center; }
        .field { display: block; margin-top: 16px; font-weight: 600; }
        .field input { display: block; width: 100%; margin-top: 6px; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface); color: var(--text); font: inherit; }
        .submit-bar { position: fixed; right: 0; bottom: 0; left: 0; padding: 12px 16px; background: var(--surface); border-top: 1px solid var(--border); }
        .submit-bar div { display: flex; align-items: center; justify-content: space-between; gap: 12px; max-width: 608px; margin: 0 auto; }
        .total { font-weight: 700; }
        .visually-hidden { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
    </style>
</head>
<body>
    <header>
        <p class="restaurant">{{ config('restaurant.name') }}</p>
        <h1>Table {{ $table->numero }}</h1>
    </header>

    <main>
        @if (session('status'))
            <div class="alert success" role="status">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert error" role="alert">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="actions">
            <form method="POST" action="{{ route('qr.calls.store', ['table' => $table->qr_token]) }}">
                @csrf
                <input type="hidden" name="type" value="serveur">
                <button type="submit" class="secondary">Appeler un serveur</button>
            </form>
            <form method="POST" action="{{ route('qr.calls.store', ['table' => $table->qr_token]) }}">
                @csrf
                <input type="hidden" name="type" value="addition">
                <button type="submit" class="secondary">Demander l’addition</button>
            </form>
        </div>
        @if (in_array('serveur', $pendingCallTypes, true))
            <p class="notice">Un serveur a été prévenu.</p>
        @endif
        @if (in_array('addition', $pendingCallTypes, true))
            <p class="notice">Votre demande d’addition est en cours.</p>
        @endif

        @if ($activeOrders->isNotEmpty())
            <section class="card">
                <h2>Vos commandes</h2>
                @foreach ($activeOrders as $order)
                    <div class="line">
                        <div>
                            <h3>Commande n° {{ $order->id }}</h3>
                            <p>{{ $order->orderItems->map(fn ($orderItem) => $orderItem->quantite.' × '.$orderItem->menuItem->nom)->join(', ') }}</p>
                            <span class="status">{{ $order->statut->label() }}</span>
                        </div>
                        <span class="price">{{ \App\Services\PdfMoneyFormatter::format($order->total) }}</span>
                    </div>
                @endforeach
            </section>
        @endif

        @if ($categories->isEmpty())
            <section class="card">
                <p>Le menu n’est pas disponible pour le moment. Appelez un serveur si besoin.</p>
            </section>
        @else
            <form method="POST" action="{{ route('qr.orders.store', ['table' => $table->qr_token]) }}" id="order-form" data-currency="{{ config('restaurant.currency') }}">
                @csrf
                @foreach ($categories as $category)
                    <section class="card">
                        <h2>{{ $category->nom }}</h2>
                        @foreach ($category->menuItems as $menuItem)
                            <div class="line">
                                <div>
                                    <h3>{{ $menuItem->nom }}</h3>
                                    @if ($menuItem->description)
                                        <p>{{ $menuItem->description }}</p>
                                    @endif
                                    <p class="price">{{ \App\Services\PdfMoneyFormatter::format($menuItem->prix) }}</p>
                                </div>
                                <label class="quantity">
                                    <span class="visually-hidden">Quantité de {{ $menuItem->nom }}</span>
                                    <input type="number" name="quantites[{{ $menuItem->id }}]" value="{{ old('quantites.'.$menuItem->id, 0) }}" min="0" max="20" inputmode="numeric" data-price="{{ $menuItem->prix }}">
                                </label>
                            </div>
                        @endforeach
                    </section>
                @endforeach

                <label class="field">
                    Votre prénom (facultatif)
                    <input type="text" name="nom_client" value="{{ old('nom_client') }}" maxlength="100" autocomplete="given-name">
                </label>
                <p class="notice">Un serveur confirmera votre commande avant qu’elle parte en cuisine.</p>

                <div class="submit-bar">
                    <div>
                        <span class="total">Total : <span id="order-total">{{ \App\Services\PdfMoneyFormatter::format(0) }}</span></span>
                        <button type="submit" class="primary">Envoyer la commande</button>
                    </div>
                </div>
            </form>
        @endif
    </main>

    <script>
        (() => {
            const form = document.getElementById('order-form');

            if (!form) {
                return;
            }

            const totalElement = document.getElementById('order-total');
            const currency = form.dataset.currency;
            const updateTotal = () => {
                let total = 0;

                form.querySelectorAll('input[data-price]').forEach((input) => {
                    const quantity = Math.max(0, parseInt(input.value, 10) || 0);
                    total += quantity * parseFloat(input.dataset.price);
                });

                totalElement.textContent = total.toLocaleString('fr-FR', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2,
                }) + ' ' + currency;
            };

            form.addEventListener('input', updateTotal);
            updateTotal();
        })();
    </script>
</body>
</html>
