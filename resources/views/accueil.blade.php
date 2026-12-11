<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light dark">
    <title>{{ config('restaurant.name') }}</title>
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
            --blanc: #FFFFFF;
            --fond: var(--blanc);
            --surface: var(--blanc);
            --texte: var(--noir);
            --texte-doux: rgba(16, 16, 16, .72);
            --bordure: rgba(16, 16, 16, .14);
            --accent: var(--dore-fonce);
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
                --accent: var(--dore);
                color-scheme: dark;
            }
        }

        :root[data-theme="sombre"] {
            --fond: var(--noir);
            --surface: rgba(255, 255, 255, .04);
            --texte: var(--blanc);
            --texte-doux: rgba(255, 255, 255, .72);
            --bordure: rgba(255, 255, 255, .16);
            --accent: var(--dore);
            color-scheme: dark;
        }

        * { box-sizing: border-box; }
        html { -webkit-text-size-adjust: 100%; }
        body { margin: 0; background: var(--fond); color: var(--texte); font-family: var(--police-texte); font-size: 1rem; line-height: 1.5; }
        .conteneur { max-width: 640px; margin: 0 auto; padding: 24px 16px calc(32px + env(safe-area-inset-bottom)); text-align: center; }
        .logo { display: flex; justify-content: center; padding: 16px; }
        .logo img { display: block; width: 128px; height: auto; object-fit: contain; }
        h1, h2 { font-family: var(--police-titre); font-weight: 600; line-height: 1.2; }
        h1 { margin: 0 0 6px; font-size: 2rem; }
        h2 { margin: 0 0 6px; font-size: 1.25rem; }
        .sous-titre { margin: 0 0 28px; color: var(--texte-doux); }
        .carte { margin: 0 0 16px; padding: 20px 18px; border: 1px solid var(--bordure); border-top: 4px solid var(--dore); border-radius: 16px; background: var(--surface); }
        .carte p { margin: 0; color: var(--texte-doux); }
        .devise { margin: 28px 0 0; color: var(--accent); font-family: var(--police-titre); font-style: italic; }
    </style>
</head>
<body>
    <main class="conteneur">
        <div class="logo">
            <picture>
                <source id="logo-sombre" srcset="{{ asset('brand/furaha-logo-compact-couleur-fond-sombre.svg') }}" media="(prefers-color-scheme: dark)">
                <img src="{{ asset('brand/furaha-logo-compact-couleur-fond-clair.svg') }}" alt="{{ config('restaurant.name') }}" width="128" height="133">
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

        <h1>{{ config('restaurant.name') }}</h1>
        <p class="sous-titre">{{ config('restaurant.address') }}</p>

        <section class="carte">
            <h2>Vous êtes à table ?</h2>
            <p>Scannez le QR code posé sur votre table pour voir le menu, commander, appeler un serveur ou réserver.</p>
        </section>

        <section class="carte">
            <h2>Vous faites partie de l’équipe ?</h2>
            <p>Ouvrez l’application {{ config('restaurant.name') }} sur votre téléphone.</p>
        </section>

        <p class="devise">Le plaisir de bien servir</p>
    </main>
</body>
</html>
