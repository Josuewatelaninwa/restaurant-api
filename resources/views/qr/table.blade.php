<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="color-scheme" content="light dark">
    <title>Table {{ $table->numero }} · {{ config('restaurant.name') }}</title>
    <script>
        try {
            var themeEnregistre = window.localStorage.getItem('furaha-theme');

            if (themeEnregistre === 'clair' || themeEnregistre === 'sombre') {
                document.documentElement.setAttribute('data-theme', themeEnregistre);
            }
        } catch (erreur) {}
    </script>
    <style>
        :root {
            --noir: #101010;
            --dore: #F59E0B;
            --dore-fonce: #8A5A00;
            --rouge: #D71920;
            --blanc: #FFFFFF;
            --fond: var(--blanc);
            --surface: var(--blanc);
            --texte: var(--noir);
            --texte-doux: rgba(16, 16, 16, .72);
            --bordure: rgba(16, 16, 16, .14);
            --bordure-champ: rgba(16, 16, 16, .55);
            --accent-texte: var(--dore-fonce);
            --focus: var(--dore-fonce);
            --segment-actif-fond: var(--noir);
            --segment-actif-texte: var(--blanc);
            --police-titre: "Fraunces", Georgia, "Times New Roman", serif;
            --police-texte: "Manrope", system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color-scheme: light;
        }

        @media (prefers-color-scheme: dark) {
            :root:not([data-theme="clair"]) {
                --fond: var(--noir);
                --surface: rgba(255, 255, 255, .04);
                --texte: var(--blanc);
                --texte-doux: rgba(255, 255, 255, .72);
                --bordure: rgba(255, 255, 255, .16);
                --bordure-champ: rgba(255, 255, 255, .5);
                --accent-texte: var(--dore);
                --focus: var(--dore);
                --segment-actif-fond: var(--dore);
                --segment-actif-texte: var(--noir);
                color-scheme: dark;
            }

            :root:not([data-theme="clair"]) .icone-lune { display: none; }
            :root:not([data-theme="clair"]) .icone-soleil { display: block; }
        }

        :root[data-theme="sombre"] {
            --fond: var(--noir);
            --surface: rgba(255, 255, 255, .04);
            --texte: var(--blanc);
            --texte-doux: rgba(255, 255, 255, .72);
            --bordure: rgba(255, 255, 255, .16);
            --bordure-champ: rgba(255, 255, 255, .5);
            --accent-texte: var(--dore);
            --focus: var(--dore);
            --segment-actif-fond: var(--dore);
            --segment-actif-texte: var(--noir);
            color-scheme: dark;
        }

        :root[data-theme="sombre"] .icone-lune { display: none; }
        :root[data-theme="sombre"] .icone-soleil { display: block; }

        * { box-sizing: border-box; }
        [hidden] { display: none !important; }
        html { -webkit-text-size-adjust: 100%; }
        body { margin: 0; background: var(--fond); color: var(--texte); font-family: var(--police-texte); font-size: 1rem; line-height: 1.5; }
        :focus-visible { outline: 3px solid var(--focus); outline-offset: 2px; }
        .conteneur { max-width: 640px; margin: 0 auto; padding: 0 16px; }
        main.conteneur { padding-bottom: calc(112px + env(safe-area-inset-bottom)); }

        .entete { display: grid; grid-template-columns: 44px 1fr 44px; align-items: center; gap: 8px; padding-top: 8px; }
        .logo { grid-column: 2; justify-self: center; padding: 16px; }
        .logo img { display: block; width: 112px; height: auto; object-fit: contain; }
        .bouton-theme { grid-column: 3; display: inline-flex; align-items: center; justify-content: center; width: 44px; height: 44px; padding: 0; border: 1px solid var(--bordure-champ); border-radius: 50%; background: transparent; color: var(--texte); cursor: pointer; }
        .bouton-theme svg { width: 22px; height: 22px; }
        .icone-soleil { display: none; }

        h1, h2 { font-family: var(--police-titre); font-weight: 600; line-height: 1.2; }
        h1 { margin: 0 0 6px; font-size: 1.75rem; text-align: center; }
        h2 { margin: 0 0 4px; font-size: 1.3rem; text-align: center; }
        h3 { margin: 0; font-size: 1rem; font-weight: 700; }
        .sous-titre { margin: 0 0 20px; color: var(--texte-doux); text-align: center; }

        .alerte { margin: 0 0 16px; padding: 12px 14px; border-radius: 12px; }
        .alerte ul { margin: 0; padding-left: 18px; }
        .alerte-succes { border: 1px solid var(--bordure); border-left: 4px solid var(--dore); text-align: center; }
        .alerte-erreur { background: var(--rouge); color: var(--blanc); }

        .champ { display: block; min-width: 0; margin: 0 0 20px; padding: 0; border: 0; }
        .champ > label, .champ > legend { display: block; width: 100%; margin-bottom: 6px; padding: 0; font-weight: 700; text-align: center; }
        .champ input[type="text"], .champ input[type="tel"], .champ input[type="date"], .champ input[type="time"], .champ select, .champ textarea { width: 100%; min-height: 48px; padding: 10px 14px; border: 1px solid var(--bordure-champ); border-radius: 12px; background: var(--fond); color: var(--texte); font: inherit; }
        .champ textarea { min-height: 72px; resize: vertical; }
        .champs-ligne { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }

        .segments { position: relative; display: grid; grid-template-columns: 1fr 1fr; overflow: hidden; border: 1px solid var(--bordure-champ); border-radius: 12px; }
        .segments input { position: absolute; width: 1px; height: 1px; margin: 0; opacity: 0; }
        .segments label { display: flex; align-items: center; justify-content: center; min-height: 48px; padding: 8px 12px; font-weight: 700; cursor: pointer; }
        .segments input:checked + label { background: var(--segment-actif-fond); color: var(--segment-actif-texte); }
        .segments input:focus-visible + label { outline: 3px solid var(--focus); outline-offset: -3px; }

        .categorie { margin: 0 0 24px; }
        .plat { display: grid; grid-template-columns: 64px 1fr; gap: 12px; padding: 14px 0; border-top: 1px solid var(--bordure); }
        .plat-sans-image { grid-template-columns: 1fr; }
        .plat img { display: block; width: 64px; height: 64px; border-radius: 12px; object-fit: cover; }
        .description { margin: 2px 0 0; color: var(--texte-doux); font-size: .9rem; }
        .plat-bas { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 12px; margin-top: 8px; }
        .prix { color: var(--accent-texte); font-weight: 700; white-space: nowrap; }
        .compteur { display: inline-flex; align-items: center; gap: 4px; margin-left: auto; }
        .compteur button { display: inline-flex; align-items: center; justify-content: center; width: 44px; height: 44px; padding: 0; border: 1px solid var(--bordure-champ); border-radius: 12px; background: transparent; color: var(--texte); font: inherit; font-size: 1.5rem; line-height: 1; cursor: pointer; }
        .compteur button:disabled { opacity: .35; cursor: not-allowed; }
        .quantite { min-width: 2.25rem; font-weight: 700; font-variant-numeric: tabular-nums; text-align: center; }

        .panier { position: fixed; right: 0; bottom: 0; left: 0; z-index: 10; padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); border-top: 1px solid var(--bordure); background: var(--fond); }
        .panier-contenu { display: flex; align-items: center; justify-content: space-between; gap: 12px; max-width: 608px; margin: 0 auto; }
        .panier-resume { margin: 0; font-weight: 700; }
        .bouton-principal { min-height: 48px; padding: 10px 22px; border: 0; border-radius: 12px; background: var(--rouge); color: var(--blanc); font: inherit; font-weight: 800; cursor: pointer; }
        .bouton-principal:disabled { opacity: .45; cursor: not-allowed; }

        .carte { margin: 0 0 24px; padding: 14px 16px; border: 1px solid var(--bordure); border-radius: 16px; background: var(--surface); }
        .carte > p { margin: 0; text-align: center; }
        .commande { display: flex; justify-content: space-between; gap: 12px; padding: 12px 0; border-top: 1px solid var(--bordure); }
        .carte h2 + .commande { border-top: 0; }
        .commande p { margin: 2px 0 0; color: var(--texte-doux); font-size: .9rem; }
        .statut { display: inline-block; margin-top: 6px; padding: 2px 10px; border: 1px solid currentColor; border-radius: 999px; color: var(--accent-texte); font-size: .85rem; font-weight: 700; }

        .aide { margin: 0 0 20px; }
        .actions { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .bouton-secondaire { width: 100%; min-height: 48px; padding: 10px 12px; border: 1px solid var(--bordure-champ); border-radius: 12px; background: transparent; color: var(--texte); font: inherit; font-weight: 700; cursor: pointer; }
        .bouton-secondaire:disabled { opacity: .45; cursor: not-allowed; }
        .note { margin: 8px 0 0; color: var(--texte-doux); font-size: .9rem; text-align: center; }

        .reservation { margin: 0 0 24px; }
        .reservation summary { display: flex; align-items: center; justify-content: center; list-style: none; }
        .reservation summary::-webkit-details-marker { display: none; }
        .reservation details[open] > summary { margin-bottom: 12px; }
        .formulaire-reservation { padding: 16px; border: 1px solid var(--bordure); border-radius: 16px; background: var(--surface); }
        .bouton-sombre { width: 100%; min-height: 48px; padding: 10px 16px; border: 0; border-radius: 12px; background: var(--segment-actif-fond); color: var(--segment-actif-texte); font: inherit; font-weight: 800; cursor: pointer; }
        .bouton-sombre:disabled { opacity: .45; cursor: not-allowed; }
        .visually-hidden { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
    </style>
</head>
<body>
    <header class="conteneur entete">
        <div class="logo">
            <picture>
                <source id="logo-sombre" srcset="{{ asset('brand/furaha-logo-compact-couleur-fond-sombre.svg') }}" media="(prefers-color-scheme: dark)">
                <img src="{{ asset('brand/furaha-logo-compact-couleur-fond-clair.svg') }}" alt="Furaha Restaurant" width="112" height="116">
            </picture>
        </div>
        <script>
            (function () {
                var theme = document.documentElement.getAttribute('data-theme');
                var source = document.getElementById('logo-sombre');

                if (source && (theme === 'clair' || theme === 'sombre')) {
                    source.media = theme === 'sombre' ? 'all' : 'not all';
                }
            })();
        </script>
        <button type="button" class="bouton-theme" id="bouton-theme" aria-label="Basculer entre le mode clair et le mode sombre" hidden>
            <svg class="icone-lune" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            <svg class="icone-soleil" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </button>
    </header>

    <main class="conteneur">
        <h1>Table {{ $table->numero }} — Bienvenue</h1>
        <p class="sous-titre">Un serveur confirmera votre commande avant qu’elle parte en cuisine.</p>

        @if (session('status'))
            <div class="alerte alerte-succes" role="status">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="alerte alerte-erreur" role="alert">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($categories->isNotEmpty())
            {{-- Le nom est hors du formulaire de commande pour que les boutons d'appel, qui ont leurs
                 propres formulaires, s'affichent juste dessous ; l'attribut form le rattache à la commande. --}}
            <div class="champ">
                <label for="nom-client">Votre nom</label>
                <input type="text" id="nom-client" name="nom_client" form="formulaire-commande" value="{{ old('nom_client') }}" maxlength="100" autocomplete="name" enterkeyhint="done" required>
            </div>
        @endif

        <section class="aide" aria-labelledby="titre-aide">
            <h2 id="titre-aide" class="visually-hidden">Besoin d’aide ?</h2>
            <div class="actions">
                <form method="POST" action="{{ route('qr.calls.store', ['table' => $table->qr_token]) }}" data-envoi-unique>
                    @csrf
                    <input type="hidden" name="type" value="serveur">
                    <button type="submit" class="bouton-secondaire">Appeler un serveur</button>
                </form>
                <form method="POST" action="{{ route('qr.calls.store', ['table' => $table->qr_token]) }}" data-envoi-unique>
                    @csrf
                    <input type="hidden" name="type" value="addition">
                    <button type="submit" class="bouton-secondaire">Demander l’addition</button>
                </form>
            </div>
            @if (in_array('serveur', $pendingCallTypes, true))
                <p class="note">Un serveur a été prévenu.</p>
            @endif
            @if (in_array('addition', $pendingCallTypes, true))
                <p class="note">Votre demande d’addition est en cours.</p>
            @endif
        </section>

        @if ($categories->isEmpty())
            <section class="carte">
                <p>Le menu n’est pas disponible pour le moment. Appelez un serveur si besoin.</p>
            </section>
        @else
            @php
                $cartUrl = route('qr.cart.update', ['table' => $table->qr_token]);
            @endphp
            <form method="POST" action="{{ route('qr.orders.store', ['table' => $table->qr_token]) }}" id="formulaire-commande" data-devise="{{ config('restaurant.currency') }}">
                @csrf
                <button type="submit" class="visually-hidden" formaction="{{ $cartUrl }}" formnovalidate name="ajuster" value="" tabindex="-1" aria-hidden="true">Actualiser le panier</button>

                <fieldset class="champ">
                    <legend>Type de commande</legend>
                    <div class="segments">
                        <input type="radio" id="type-sur-place" name="type" value="sur_place" @checked(old('type') !== 'emporter')>
                        <label for="type-sur-place">Sur place</label>
                        <input type="radio" id="type-emporter" name="type" value="emporter" @checked(old('type') === 'emporter')>
                        <label for="type-emporter">À emporter</label>
                    </div>
                </fieldset>

                @foreach ($categories as $category)
                    <section class="categorie">
                        <h2>{{ $category->nom }}</h2>
                        @foreach ($category->menuItems as $menuItem)
                            @php
                                $quantity = $cartQuantities[$menuItem->id] ?? 0;
                            @endphp
                            <article class="plat{{ $menuItem->image ? '' : ' plat-sans-image' }}" id="plat-{{ $menuItem->id }}" data-plat data-nom="{{ $menuItem->nom }}" data-prix-centimes="{{ \App\Services\MoneyAmount::toCents((string) $menuItem->getRawOriginal('prix')) }}">
                                @if ($menuItem->image)
                                    <img src="{{ asset('storage/'.$menuItem->image) }}" alt="" width="64" height="64" loading="lazy" decoding="async">
                                @endif
                                <div>
                                    <h3>{{ $menuItem->nom }}</h3>
                                    @if ($menuItem->description)
                                        <p class="description">{{ $menuItem->description }}</p>
                                    @endif
                                    <div class="plat-bas">
                                        <span class="prix">{{ \App\Services\PdfMoneyFormatter::format($menuItem->prix) }}</span>
                                        <div class="compteur">
                                            <button type="submit" formaction="{{ $cartUrl }}" formnovalidate name="ajuster" value="{{ $menuItem->id }}:moins" data-action="moins" aria-label="Retirer un {{ $menuItem->nom }}" @disabled($quantity === 0)>&minus;</button>
                                            <span class="quantite" data-quantite>{{ $quantity }}</span>
                                            <button type="submit" formaction="{{ $cartUrl }}" formnovalidate name="ajuster" value="{{ $menuItem->id }}:plus" data-action="plus" aria-label="Ajouter un {{ $menuItem->nom }}" @disabled($quantity >= 20)>+</button>
                                            <input type="hidden" name="quantites[{{ $menuItem->id }}]" value="{{ $quantity }}" data-champ-quantite @disabled($quantity === 0)>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </section>
                @endforeach

                <div class="panier">
                    <div class="panier-contenu">
                        <p class="panier-resume" id="panier-resume">
                            @if ($cartItemCount === 0)
                                Panier vide
                            @else
                                {{ $cartItemCount }} {{ $cartItemCount > 1 ? 'articles' : 'article' }} · {{ \App\Services\PdfMoneyFormatter::format($cartTotal) }}
                            @endif
                        </p>
                        <button type="submit" class="bouton-principal" id="bouton-commander">Commander</button>
                    </div>
                </div>
                <p class="visually-hidden" id="annonce-panier" aria-live="polite"></p>
            </form>
        @endif

        @if ($activeOrders->isNotEmpty())
            <section class="carte">
                <h2>Vos commandes</h2>
                @foreach ($activeOrders as $order)
                    <div class="commande">
                        <div>
                            <h3>Commande n° {{ $order->id }}</h3>
                            <p>{{ $order->type === 'emporter' ? 'À emporter' : 'Sur place' }}@if ($order->nom_client) · {{ $order->nom_client }}@endif</p>
                            <p>{{ $order->orderItems->map(fn ($orderItem) => $orderItem->quantite.' × '.$orderItem->menuItem->nom)->join(', ') }}</p>
                            <span class="statut">{{ $order->statut->label() }}</span>
                        </div>
                        <span class="prix">{{ \App\Services\PdfMoneyFormatter::format($order->total) }}</span>
                    </div>
                @endforeach
            </section>
        @endif

        <section class="reservation" id="reservation">
            <details @if ($errors->reservation->any()) open @endif>
                <summary class="bouton-secondaire">Réserver une table</summary>
                <form method="POST" action="{{ route('qr.reservations.store', ['table' => $table->qr_token]) }}" class="formulaire-reservation" data-envoi-unique>
                    @csrf
                    @if ($errors->reservation->any())
                        <div class="alerte alerte-erreur" role="alert">
                            <ul>
                                @foreach ($errors->reservation->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="champ">
                        <label for="reservation-nom">Votre nom</label>
                        <input type="text" id="reservation-nom" name="nom_client" value="{{ old('nom_client') }}" maxlength="100" autocomplete="name" required>
                    </div>

                    <div class="champ">
                        <label for="reservation-telephone">Téléphone</label>
                        <input type="tel" id="reservation-telephone" name="telephone" value="{{ old('telephone') }}" maxlength="30" autocomplete="tel" inputmode="tel" required>
                    </div>

                    <div class="champs-ligne">
                        <div class="champ">
                            <label for="reservation-date">Date</label>
                            <input type="date" id="reservation-date" name="date" value="{{ old('date') }}" min="{{ $reservationMinDate }}" max="{{ $reservationMaxDate }}" required>
                        </div>
                        <div class="champ">
                            <label for="reservation-heure">Heure</label>
                            <input type="time" id="reservation-heure" name="heure" value="{{ old('heure') }}" required>
                        </div>
                    </div>

                    <div class="champ">
                        <label for="reservation-personnes" id="libelle-personnes">Nombre de personnes</label>
                        <select id="reservation-personnes" name="nombre_personnes">
                            @for ($people = 1; $people <= 20; $people++)
                                <option value="{{ $people }}" @selected((int) old('nombre_personnes', 2) === $people)>{{ $people }}</option>
                            @endfor
                        </select>
                        <div class="compteur" role="group" aria-labelledby="libelle-personnes" data-compteur-personnes hidden>
                            <button type="button" data-personnes="-1" aria-label="Retirer une personne">&minus;</button>
                            <span class="quantite" data-personnes-affichage aria-live="polite">{{ (int) old('nombre_personnes', 2) }}</span>
                            <button type="button" data-personnes="1" aria-label="Ajouter une personne">+</button>
                        </div>
                    </div>

                    <div class="champ">
                        <label for="reservation-note">Note (facultatif)</label>
                        <textarea id="reservation-note" name="note" maxlength="255" rows="2">{{ old('note') }}</textarea>
                    </div>

                    <button type="submit" class="bouton-sombre">Envoyer la demande</button>
                </form>
            </details>
        </section>
    </main>

    <script>
        (function () {
            var racine = document.documentElement;
            var CLE_THEME = 'furaha-theme';
            var CLE_NOM = 'furaha-nom-client';
            var QUANTITE_MAX = 20;

            function lire(cle) {
                try {
                    return window.localStorage.getItem(cle);
                } catch (erreur) {
                    return null;
                }
            }

            function ecrire(cle, valeur) {
                try {
                    window.localStorage.setItem(cle, valeur);
                } catch (erreur) {}
            }

            var requeteSombre = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
            var boutonTheme = document.getElementById('bouton-theme');
            var sourceLogoSombre = document.getElementById('logo-sombre');

            function themeEffectif() {
                var themeForce = racine.getAttribute('data-theme');

                if (themeForce === 'clair' || themeForce === 'sombre') {
                    return themeForce;
                }

                return requeteSombre && requeteSombre.matches ? 'sombre' : 'clair';
            }

            function afficherTheme() {
                var theme = themeEffectif();

                if (sourceLogoSombre) {
                    sourceLogoSombre.media = racine.hasAttribute('data-theme')
                        ? (theme === 'sombre' ? 'all' : 'not all')
                        : '(prefers-color-scheme: dark)';
                }

                if (boutonTheme) {
                    boutonTheme.setAttribute('aria-label', theme === 'sombre' ? 'Passer en mode clair' : 'Passer en mode sombre');
                }
            }

            if (boutonTheme) {
                boutonTheme.hidden = false;
                boutonTheme.addEventListener('click', function () {
                    var themeSuivant = themeEffectif() === 'sombre' ? 'clair' : 'sombre';

                    racine.setAttribute('data-theme', themeSuivant);
                    ecrire(CLE_THEME, themeSuivant);
                    afficherTheme();
                });
            }

            if (requeteSombre && requeteSombre.addEventListener) {
                requeteSombre.addEventListener('change', afficherTheme);
            }

            afficherTheme();

            var formulairesAppel = document.querySelectorAll('form[data-envoi-unique]');

            formulairesAppel.forEach(function (formulaireAppel) {
                formulaireAppel.addEventListener('submit', function () {
                    formulaireAppel.querySelector('button[type="submit"]').disabled = true;
                });
            });

            var detailsReservation = document.querySelector('#reservation details');
            var nomReservation = document.getElementById('reservation-nom');
            var selectPersonnes = document.getElementById('reservation-personnes');
            var compteurPersonnes = document.querySelector('[data-compteur-personnes]');

            if (nomReservation) {
                if (nomReservation.value === '') {
                    nomReservation.value = lire(CLE_NOM) || '';
                }

                nomReservation.addEventListener('input', function () {
                    ecrire(CLE_NOM, nomReservation.value.trim());
                });

                detailsReservation.addEventListener('toggle', function () {
                    var champNomCommande = document.getElementById('nom-client');

                    if (detailsReservation.open && nomReservation.value === '' && champNomCommande) {
                        nomReservation.value = champNomCommande.value.trim();
                    }
                });
            }

            if (selectPersonnes && compteurPersonnes) {
                var PERSONNES_MAX = 20;
                var affichagePersonnes = compteurPersonnes.querySelector('[data-personnes-affichage]');
                var boutonRetirerPersonne = compteurPersonnes.querySelector('[data-personnes="-1"]');
                var boutonAjouterPersonne = compteurPersonnes.querySelector('[data-personnes="1"]');
                var afficherPersonnes = function () {
                    var nombre = parseInt(selectPersonnes.value, 10) || 1;

                    affichagePersonnes.textContent = String(nombre);
                    boutonRetirerPersonne.disabled = nombre <= 1;
                    boutonAjouterPersonne.disabled = nombre >= PERSONNES_MAX;
                };

                [boutonRetirerPersonne, boutonAjouterPersonne].forEach(function (bouton) {
                    bouton.addEventListener('click', function () {
                        var pas = parseInt(bouton.getAttribute('data-personnes'), 10);
                        var nombre = Math.min(PERSONNES_MAX, Math.max(1, (parseInt(selectPersonnes.value, 10) || 1) + pas));

                        selectPersonnes.value = String(nombre);
                        afficherPersonnes();

                        if (bouton.disabled) {
                            (bouton === boutonRetirerPersonne ? boutonAjouterPersonne : boutonRetirerPersonne).focus();
                        }
                    });
                });

                selectPersonnes.hidden = true;
                compteurPersonnes.hidden = false;
                afficherPersonnes();
            }

            var formulaire = document.getElementById('formulaire-commande');
            var champNom = document.getElementById('nom-client');
            var boutonCommander = document.getElementById('bouton-commander');

            window.addEventListener('pageshow', function (evenement) {
                if (!evenement.persisted) {
                    return;
                }

                formulairesAppel.forEach(function (formulaireAppel) {
                    formulaireAppel.querySelector('button[type="submit"]').disabled = false;
                });

                if (formulaire) {
                    boutonCommander.textContent = 'Commander';
                    mettreAJourPanier();
                }
            });

            if (!formulaire) {
                return;
            }

            var resume = document.getElementById('panier-resume');
            var annonce = document.getElementById('annonce-panier');
            var devise = formulaire.getAttribute('data-devise');
            var plats = formulaire.querySelectorAll('[data-plat]');

            function formaterMontant(centimes) {
                var parties = (centimes / 100).toFixed(2).split('.');

                return parties[0].replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ',' + parties[1] + ' ' + devise;
            }

            function quantiteDe(plat) {
                return parseInt(plat.querySelector('[data-champ-quantite]').value, 10) || 0;
            }

            function mettreAJourPanier() {
                var articles = 0;
                var totalCentimes = 0;

                plats.forEach(function (plat) {
                    var quantite = quantiteDe(plat);

                    articles += quantite;
                    totalCentimes += quantite * (parseInt(plat.getAttribute('data-prix-centimes'), 10) || 0);
                });

                resume.textContent = articles === 0
                    ? 'Panier vide'
                    : articles + (articles > 1 ? ' articles' : ' article') + ' · ' + formaterMontant(totalCentimes);
                boutonCommander.disabled = articles === 0 || champNom.value.trim() === '';
            }

            function changerQuantite(plat, pas, boutonAppuye) {
                var champ = plat.querySelector('[data-champ-quantite]');
                var boutonMoins = plat.querySelector('[data-action="moins"]');
                var boutonPlus = plat.querySelector('[data-action="plus"]');
                var quantite = Math.min(QUANTITE_MAX, Math.max(0, quantiteDe(plat) + pas));

                champ.value = String(quantite);
                champ.disabled = quantite === 0;
                plat.querySelector('[data-quantite]').textContent = String(quantite);
                boutonMoins.disabled = quantite === 0;
                boutonPlus.disabled = quantite === QUANTITE_MAX;

                if (boutonAppuye.disabled) {
                    (boutonAppuye === boutonMoins ? boutonPlus : boutonMoins).focus();
                }

                annonce.textContent = plat.getAttribute('data-nom') + ' : ' + quantite;
                mettreAJourPanier();
            }

            formulaire.addEventListener('click', function (evenement) {
                var bouton = evenement.target.closest('button[data-action]');

                if (!bouton) {
                    return;
                }

                evenement.preventDefault();
                changerQuantite(bouton.closest('[data-plat]'), bouton.getAttribute('data-action') === 'plus' ? 1 : -1, bouton);
            });

            formulaire.addEventListener('submit', function (evenement) {
                if (evenement.submitter && evenement.submitter !== boutonCommander) {
                    evenement.preventDefault();

                    return;
                }

                mettreAJourPanier();

                if (boutonCommander.disabled) {
                    evenement.preventDefault();

                    return;
                }

                boutonCommander.disabled = true;
                boutonCommander.textContent = 'Envoi en cours…';
            });

            champNom.addEventListener('keydown', function (evenement) {
                if (evenement.key === 'Enter') {
                    evenement.preventDefault();
                    champNom.blur();
                }
            });

            if (champNom.value === '') {
                champNom.value = lire(CLE_NOM) || '';
            }

            champNom.addEventListener('input', function () {
                ecrire(CLE_NOM, champNom.value.trim());
                mettreAJourPanier();
            });

            mettreAJourPanier();
        })();
    </script>
</body>
</html>
