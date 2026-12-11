# Déploiement de Furaha Restaurant sur un VPS Ubuntu

Ce guide installe l'API, la page QR des clients et le serveur temps réel sur un VPS **Ubuntu 24.04**, derrière Nginx, en HTTPS. Compte une demi-journée la première fois.

Dans tout le guide :

- `furaha.example.com` est à remplacer par le vrai nom de domaine ;
- l'application est installée dans `/var/www/furaha` ;
- les commandes sont lancées avec un compte qui a les droits `sudo`.

## 1. Avant de commencer

- Un VPS Ubuntu 24.04 avec au moins 2 Go de mémoire, et son adresse IP.
- Un nom de domaine dont l'enregistrement DNS `A` pointe vers cette adresse IP.
- Le port 22 (SSH), 80 (HTTP) et 443 (HTTPS) ouverts. Reverb passe par le port 443 grâce à Nginx : le port 8080 reste fermé au public.

```bash
sudo apt update && sudo apt upgrade -y
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw enable
```

## 2. PHP 8.3 et ses extensions

Ubuntu 24.04 fournit PHP 8.3.

```bash
sudo apt install -y php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml \
    php8.3-curl php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath unzip git
```

Composer :

```bash
cd /tmp
curl -sS https://getcomposer.org/installer -o composer-setup.php
sudo php composer-setup.php --install-dir=/usr/local/bin --filename=composer
```

## 3. MySQL avec un compte dédié

```bash
sudo apt install -y mysql-server
sudo mysql_secure_installation
sudo mysql
```

Dans la console MySQL, en remplaçant les mots de passe par des mots de passe longs et différents :

```sql
CREATE DATABASE restaurant_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Compte de l'application : droits sur cette base seulement.
CREATE USER 'furaha'@'localhost' IDENTIFIED BY 'MOT_DE_PASSE_APPLICATION';
GRANT ALL PRIVILEGES ON restaurant_db.* TO 'furaha'@'localhost';

-- Compte des sauvegardes : lecture seule.
CREATE USER 'furaha_backup'@'localhost' IDENTIFIED BY 'MOT_DE_PASSE_SAUVEGARDE';
GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES ON restaurant_db.* TO 'furaha_backup'@'localhost';

FLUSH PRIVILEGES;
EXIT;
```

Le compte `root` de MySQL ne sert plus à l'application.

## 4. Installer l'application

```bash
sudo mkdir -p /var/www/furaha
sudo chown $USER:www-data /var/www/furaha
git clone https://github.com/Josuewatelaninwa/restaurant-api.git /var/www/furaha
cd /var/www/furaha
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

## 5. Le fichier .env de production

Ouvrir `.env` (`nano .env`) et régler au minimum :

```dotenv
APP_NAME="Furaha Restaurant"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://furaha.example.com

LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=warning

DB_DATABASE=restaurant_db
DB_USERNAME=furaha
DB_PASSWORD=MOT_DE_PASSE_APPLICATION

SESSION_SECURE_COOKIE=true
TRUSTED_PROXIES=127.0.0.1

REVERB_APP_ID=identifiant-aleatoire
REVERB_APP_KEY=cle-publique-aleatoire
REVERB_APP_SECRET=secret-aleatoire
REVERB_HOST=furaha.example.com
REVERB_PORT=443
REVERB_SCHEME=https
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080

RESTAURANT_NAME="Furaha Restaurant"
RESTAURANT_ADDRESS="Adresse complète du restaurant"
RESTAURANT_PHONE="Téléphone du restaurant"
RESTAURANT_CURRENCY=USD
RESTAURANT_INVOICE_LEGAL_MENTIONS="RCCM : ... · Id. Nat. : ... · NIF : ..."
```

Les trois valeurs `REVERB_APP_*` peuvent être générées avec `php -r "echo bin2hex(random_bytes(16)), PHP_EOL;"`. Les mentions légales doivent être justes avant la première facture : chaque facture émise est figée.

`TRUSTED_PROXIES=127.0.0.1` convient quand Nginx tourne sur le même serveur. Derrière un service comme Cloudflare, mettre les adresses de ce service à la place.

## 6. Base, fichiers et premier administrateur

```bash
php artisan migrate --force
php artisan storage:link
php artisan admin:create
php artisan optimize
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
```

Ne jamais lancer `php artisan db:seed` ici : en production, il refuse de toute façon de créer les comptes de démonstration.

`php artisan optimize` met en cache la configuration, les routes, les événements et les vues. Après chaque modification du `.env`, le relancer.

## 7. Nginx

Créer `/etc/nginx/sites-available/furaha` :

```nginx
server {
    listen 80;
    server_name furaha.example.com;
    root /var/www/furaha/public;
    index index.php;
    charset utf-8;
    client_max_body_size 8M;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    # Temps réel : Reverb écoute en local sur le port 8080.
    location ~ ^/(app|apps)/ {
        proxy_http_version 1.1;
        proxy_set_header Host $http_host;
        proxy_set_header Scheme $scheme;
        proxy_set_header SERVER_PORT $server_port;
        proxy_set_header REMOTE_ADDR $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "Upgrade";
        proxy_pass http://127.0.0.1:8080;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

`client_max_body_size 8M` laisse passer les photos (2 Mo au plus) avec de la marge.

```bash
sudo ln -s /etc/nginx/sites-available/furaha /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

## 8. HTTPS avec Let's Encrypt

Un seul certificat couvre l'API (`/api/v1`), la page QR (`/t/...`) et Reverb (`wss://.../app`), car tout passe par le même nom de domaine.

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d furaha.example.com
```

Certbot modifie la configuration Nginx, redirige le HTTP vers le HTTPS et renouvelle le certificat tout seul. Vérifier le renouvellement avec `sudo certbot renew --dry-run`.

## 9. Processus permanents avec Supervisor

```bash
sudo apt install -y supervisor
```

Créer `/etc/supervisor/conf.d/furaha-queue.conf` :

```ini
[program:furaha-queue]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/furaha/artisan queue:work --sleep=3 --tries=3 --max-time=3600
directory=/var/www/furaha
user=www-data
numprocs=1
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=3600
redirect_stderr=true
stdout_logfile=/var/www/furaha/storage/logs/queue.log
```

Créer `/etc/supervisor/conf.d/furaha-reverb.conf` :

```ini
[program:furaha-reverb]
command=php /var/www/furaha/artisan reverb:start --host=127.0.0.1 --port=8080
directory=/var/www/furaha
user=www-data
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
minfds=10000
redirect_stderr=true
stdout_logfile=/var/www/furaha/storage/logs/reverb.log
```

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status
```

Les deux programmes doivent afficher `RUNNING`. Sans `furaha-queue`, aucun écran ne se met à jour en temps réel, sans message d'erreur.

## 10. Tâche planifiée

Le planificateur supprime chaque jour les tokens expirés et, chaque nuit à 3 h, anonymise les réservations de plus de 12 mois (commande `reservations:anonymize` : le nom et le téléphone du client sont remplacés, le reste est gardé pour les statistiques).

```bash
sudo crontab -u www-data -e
```

Ajouter la ligne :

```cron
* * * * * cd /var/www/furaha && php artisan schedule:run >> /dev/null 2>&1
```

Vérifier avec `sudo -u www-data php /var/www/furaha/artisan schedule:list`.

## 11. Sauvegardes

Le script `scripts/backup.sh` sauvegarde chaque jour la base et les photos, garde 30 jours de copies et peut les envoyer sur un autre serveur.

### Mise en place

1. Rendre le script exécutable :

    ```bash
    chmod +x /var/www/furaha/scripts/backup.sh
    ```

2. Donner au script le compte MySQL de sauvegarde, dans un fichier lisible par `root` seulement :

    ```bash
    sudo nano /root/.furaha-backup.cnf
    ```

    ```ini
    [client]
    user=furaha_backup
    password=MOT_DE_PASSE_SAUVEGARDE
    ```

    ```bash
    sudo chmod 600 /root/.furaha-backup.cnf
    ```

3. Préparer la copie hors du serveur. Sur un **autre** serveur, créer un compte `sauvegarde` accessible en SSH, puis depuis le VPS :

    ```bash
    sudo ssh-keygen -t ed25519 -f /root/.ssh/furaha_backup -N ""
    sudo ssh-copy-id -i /root/.ssh/furaha_backup.pub sauvegarde@serveur-distant
    ```

4. Programmer la sauvegarde chaque nuit à 3 h 30 :

    ```bash
    sudo crontab -e
    ```

    ```cron
    30 3 * * * REMOTE_TARGET="sauvegarde@serveur-distant:/sauvegardes/furaha" RSYNC_RSH="ssh -i /root/.ssh/furaha_backup" /var/www/furaha/scripts/backup.sh >> /var/log/furaha-backup.log 2>&1
    ```

5. Lancer une première fois à la main et vérifier les fichiers créés :

    ```bash
    sudo REMOTE_TARGET="sauvegarde@serveur-distant:/sauvegardes/furaha" RSYNC_RSH="ssh -i /root/.ssh/furaha_backup" /var/www/furaha/scripts/backup.sh
    ls -lh /var/backups/furaha
    ```

Les copies envoyées sur l'autre serveur ne sont jamais effacées par le script : si le VPS est piraté ou effacé, elles restent intactes. Faire le ménage de ce côté de temps en temps.

### Restauration

À tester une première fois dès la mise en place, puis une fois par mois, idéalement sur un serveur de test.

```bash
cd /var/www/furaha
php artisan down

# 1. Base de données (remplace tout le contenu actuel)
gunzip < /var/backups/furaha/base_AAAA-MM-JJ_HHMM.sql.gz | mysql -u furaha -p restaurant_db

# 2. Photos des plats et des comptes
sudo tar -xzf /var/backups/furaha/photos_AAAA-MM-JJ_HHMM.tar.gz -C /var/www/furaha/storage/app
sudo chown -R www-data:www-data storage

php artisan optimize
php artisan up
```

Ouvrir ensuite l'app, vérifier les dernières commandes et télécharger une facture pour contrôler la restauration.

## 12. App Flutter

Dans la configuration de production de l'app (fichier `config/*.json`, hors de Git) :

| Clé | Valeur |
| --- | --- |
| `API_BASE_URL` | `https://furaha.example.com/api/v1` |
| `REVERB_HOST` | `furaha.example.com` |
| `REVERB_PORT` | `443` |
| `REVERB_SCHEME` | `wss` |
| `REVERB_APP_KEY` | la même valeur que `REVERB_APP_KEY` du serveur |

La version finale (release) de l'app refuse le HTTP simple : le HTTPS est obligatoire.

## 13. Réimprimer les QR codes

L'adresse de chaque QR code est construite avec `APP_URL`. Les QR codes imprimés pendant le développement pointent vers le PC et ne marcheront plus.

**Après** le passage à l'adresse définitive, réimprimer les QR codes de toutes les tables depuis l'app (planche de QR codes de l'administrateur), puis remplacer ceux posés sur les tables.

## 14. Mettre à jour l'application

```bash
cd /var/www/furaha
php artisan down
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
php artisan queue:restart
sudo supervisorctl restart furaha-reverb
php artisan up
```

## 15. Vérifications finales

- `https://furaha.example.com/up` répond « Application up ». Un service de surveillance gratuit peut l'appeler toutes les 5 minutes et prévenir par e-mail.
- `https://furaha.example.com/` affiche la page d'accueil Furaha.
- `https://furaha.example.com/docs/api` répond 403 : la documentation est fermée en production.
- Connexion depuis l'app, prise d'une commande, et arrivée de la commande en cuisine sans recharger l'écran.
- Impression d'un ticket et d'une facture.
- `sudo supervisorctl status` affiche les deux programmes en `RUNNING`.
