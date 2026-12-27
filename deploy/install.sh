#!/usr/bin/env bash
# Installs SafeLab on a fresh Ubuntu 24.04 server, or updates it. Safe to run again.
#   tar -xzf safelab-release.tar.gz && sudo bash deploy/install.sh lab.example.com
# The name must already point to this server: Caddy then gets the https certificate by itself.
set -euo pipefail
domain=${1:-}
if [[ $EUID -ne 0 || ! $domain =~ ^[a-z0-9.-]+$ ]]; then echo "Usage: sudo bash deploy/install.sh lab.example.com" >&2; exit 1; fi
here=$(cd "$(dirname "$0")/.." && pwd)
app=/var/www/safelab
export DEBIAN_FRONTEND=noninteractive COMPOSER_ALLOW_SUPERUSER=1

echo "== Programs"
apt-get update -qq
apt-get install -y -qq caddy mariadb-server composer rsync cron unzip php8.3-{fpm,cli,mysql,mbstring,xml,curl,gd,zip,intl,bcmath} >/dev/null
command -v systemctl >/dev/null && [[ -d /run/systemd/system ]] && live=1 || live=0
[[ $live = 1 ]] && systemctl enable --now mariadb php8.3-fpm caddy cron >/dev/null

# Free servers have 1 GB of memory: without swap, installing packages or a big PDF can stop the database.
if [[ $live = 1 && $(awk '/MemTotal/{print $2}' /proc/meminfo) -lt 2000000 && -z $(swapon --noheadings) ]]; then
    fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile >/dev/null && swapon /swapfile
    grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

echo "== Code"
mkdir -p "$app"
# .env, uploads and logs belong to this server and are never replaced by a release.
rsync -a --delete --exclude=/.env --exclude=/storage --exclude=/public/storage --exclude=/vendor --exclude=/bootstrap/cache "$here/backend/" "$app/"
mkdir -p "$app"/bootstrap/cache "$app"/storage/{app/public,app/private,logs,framework/{cache/data,sessions,views}}
cd "$app"
new=0
if [[ ! -f .env ]]; then
    new=1
    password=$(openssl rand -hex 24)
    (umask 077; cat > .env <<ENV
APP_NAME="SafeLab Sentinel"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://$domain
APP_OPERATIONAL_TIMEZONE=Asia/Kuala_Lumpur
LOG_CHANNEL=daily
LOG_LEVEL=warning
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=safelab
DB_USERNAME=safelab
DB_PASSWORD=$password
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=database
CACHE_STORE=database
FILESYSTEM_DISK=local
MAIL_MAILER=log
ENV
    )
fi
# Every run, so an install that stopped half way can simply be started again.
password=$(sed -n 's/^DB_PASSWORD=//p' .env)
mysql <<SQL
CREATE DATABASE IF NOT EXISTS safelab CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'safelab'@'127.0.0.1' IDENTIFIED BY '$password';
CREATE USER IF NOT EXISTS 'safelab'@'localhost' IDENTIFIED BY '$password';
ALTER USER 'safelab'@'127.0.0.1' IDENTIFIED BY '$password';
ALTER USER 'safelab'@'localhost' IDENTIFIED BY '$password';
GRANT ALL PRIVILEGES ON safelab.* TO 'safelab'@'127.0.0.1', 'safelab'@'localhost';
SQL
sed -i "s#^APP_URL=.*#APP_URL=https://$domain#" .env
composer install --no-dev --optimize-autoloader --no-interaction --quiet
if grep -q '^APP_KEY=$' .env; then php artisan key:generate --force --quiet; fi
php artisan storage:link --force --quiet

echo "== Database"
php artisan migrate --force
php artisan optimize --quiet
chown -R root:www-data "$app"
chown -R www-data:www-data "$app/storage" "$app/bootstrap/cache"
chmod 640 .env

echo "== Website, queue and every-minute checks"
# Photos go up to 10 MB and floor plans are PDFs.
cat > /etc/php/8.3/fpm/conf.d/90-safelab.ini <<'INI'
upload_max_filesize=20M
post_max_size=25M
memory_limit=256M
INI
cat > /etc/caddy/Caddyfile <<CADDY
$domain {
    root * $app/public
    encode gzip
    header {
        Strict-Transport-Security "max-age=31536000"
        X-Content-Type-Options nosniff
        X-Frame-Options SAMEORIGIN
    }
    header /manifest.webmanifest Content-Type application/manifest+json
    php_fastcgi unix//run/php/php8.3-fpm.sock
    file_server
}
CADDY
cat > /etc/systemd/system/safelab-queue.service <<UNIT
[Unit]
Description=SafeLab queue: Telegram messages and AI answers
After=mariadb.service

[Service]
User=www-data
WorkingDirectory=$app
ExecStart=/usr/bin/php artisan queue:work --sleep=1 --tries=3 --timeout=120 --max-time=3600
Restart=always
RestartSec=2

[Install]
WantedBy=multi-user.target
UNIT
echo "* * * * * www-data cd $app && /usr/bin/php artisan schedule:run >/dev/null 2>&1" > /etc/cron.d/safelab
# A copy of the database every night, kept for 7 days.
cat > /etc/cron.daily/safelab-backup <<'BACKUP'
#!/bin/sh
mkdir -p -m 700 /var/backups/safelab
mysqldump --single-transaction safelab | gzip > "/var/backups/safelab/$(date +%F).sql.gz"
find /var/backups/safelab -name '*.sql.gz' -mtime +7 -delete
BACKUP
chmod 755 /etc/cron.daily/safelab-backup
if [[ $live = 1 ]]; then
    systemctl daemon-reload
    systemctl restart php8.3-fpm
    systemctl reload caddy
    systemctl enable --quiet safelab-queue
    systemctl restart safelab-queue
fi
echo "Done: https://$domain"
[[ $new = 1 ]] && echo "The database is empty. Next: deploy/import-data.sh"
exit 0
