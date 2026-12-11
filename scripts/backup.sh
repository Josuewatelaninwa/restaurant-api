#!/usr/bin/env bash
#
# Sauvegarde quotidienne de Furaha Restaurant : base MySQL et photos (storage/app/public).
#
# - garde RETENTION_DAYS jours de copies dans BACKUP_DIR ;
# - envoie les copies sur un autre serveur si REMOTE_TARGET est renseigné (rsync sans
#   suppression : les copies distantes survivent si ce serveur est effacé) ;
# - lit le compte MySQL dans MYSQL_DEFAULTS_FILE, jamais en clair dans ce script.
#
# Mise en place et restauration : docs/DEPLOIEMENT.md, partie 11.

set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/furaha}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/furaha}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"
DB_NAME="${DB_NAME:-restaurant_db}"
MYSQL_DEFAULTS_FILE="${MYSQL_DEFAULTS_FILE:-/root/.furaha-backup.cnf}"
REMOTE_TARGET="${REMOTE_TARGET:-}"

stamp="$(date +%Y-%m-%d_%H%M)"
database_file="$BACKUP_DIR/base_$stamp.sql.gz"
photos_file="$BACKUP_DIR/photos_$stamp.tar.gz"

umask 077
mkdir -p "$BACKUP_DIR"

echo "[$(date '+%F %T')] Début de la sauvegarde"

mysqldump --defaults-extra-file="$MYSQL_DEFAULTS_FILE" \
    --single-transaction --no-tablespaces --routines --triggers \
    --default-character-set=utf8mb4 "$DB_NAME" | gzip > "$database_file"
gzip -t "$database_file"
echo "Base : $database_file ($(du -h "$database_file" | cut -f1))"

tar -czf "$photos_file" -C "$APP_DIR/storage/app" public
gzip -t "$photos_file"
echo "Photos : $photos_file ($(du -h "$photos_file" | cut -f1))"

find "$BACKUP_DIR" -maxdepth 1 -type f \( -name 'base_*.sql.gz' -o -name 'photos_*.tar.gz' \) \
    -mtime +"$RETENTION_DAYS" -delete

if [ -n "$REMOTE_TARGET" ]; then
    rsync -a "$database_file" "$photos_file" "$REMOTE_TARGET/"
    echo "Copie hors serveur : $REMOTE_TARGET"
else
    echo "Attention : REMOTE_TARGET est vide, aucune copie hors serveur."
fi

echo "[$(date '+%F %T')] Sauvegarde terminée"
