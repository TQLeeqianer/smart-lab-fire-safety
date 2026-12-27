#!/usr/bin/env bash
# Replaces this server's data with a copy from the lab computer: database, uploaded files and the encryption key.
#   sudo bash deploy/import-data.sh data-folder --trial    a copy to try: sends no Telegram, email or WhatsApp
#   sudo bash deploy/import-data.sh data-folder --live     the real move: the lab computer must be stopped first
# data-folder holds database.sql, app.key (the APP_KEY value) and files/ (a copy of backend/storage/app).
set -euo pipefail
data=${1:-}; mode=${2:-}
if [[ $EUID -ne 0 || ! -f $data/database.sql || ! -f $data/app.key || ! $mode =~ ^--(trial|live)$ ]]; then sed -n 2,5p "$0" >&2; exit 1; fi
data=$(cd "$data" && pwd)
app=/var/www/safelab
cd "$app"
key=$(tr -d '\r\n' < "$data/app.key")
[[ $key =~ ^base64:[A-Za-z0-9+/=]{44}$ ]] || { echo "app.key is not an APP_KEY value" >&2; exit 1; }

# Nothing may read the imported Telegram settings before a trial copy has them switched off.
live=0; [[ -d /run/systemd/system ]] && live=1
php artisan down --quiet || true
[[ $live = 1 ]] && systemctl stop safelab-queue cron
mkdir -p -m 700 /var/backups/safelab
mysqldump --single-transaction safelab | gzip > "/var/backups/safelab/before-import-$(date +%F-%H%M%S).sql.gz"

mysql -e 'DROP DATABASE safelab; CREATE DATABASE safelab CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'
mysql safelab < "$data/database.sql"
# Old sign-ins and half-sent jobs stay behind.
for table in sessions jobs cache cache_locks; do mysql safelab -e "DELETE FROM $table"; done
if [[ $mode = --trial ]]; then
    mysql safelab -e 'UPDATE telegram_bot_settings SET is_active = 0; UPDATE notification_recipients SET is_active = 0; UPDATE push_devices SET is_active = 0;'
fi
# The website must be able to read the photos whatever permissions the copied folder came with.
[[ -d $data/files ]] && rsync -a --chmod=D755,F644 "$data/files/" storage/app/
sed -i "s#^APP_KEY=.*#APP_KEY=$key#" .env
php artisan migrate --force
php artisan optimize --quiet
chown -R www-data:www-data storage bootstrap/cache
php artisan up --quiet
if [[ $live = 1 ]]; then systemctl restart php8.3-fpm; systemctl start safelab-queue cron; fi
echo "Imported ($mode)."
[[ $mode = --live ]] && echo "Now press Register Webhook in Settings, print the QR codes again and point the ESP32 at this server."
exit 0
