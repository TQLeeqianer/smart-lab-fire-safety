# Putting SafeLab on a server

One Ubuntu 24.04 server (2 GB memory is comfortable; with 1 GB the installer adds swap) runs everything: the website with https (Caddy), PHP, MariaDB,
the queue that sends Telegram messages, and the checks that run every minute. The address then never changes.

| File | What it does |
| --- | --- |
| `azure-create.sh` | Makes a free-size server in an Azure for Students subscription, from Azure Cloud Shell |
| `make-release.sh` | Packs the committed code and built page styles into `safelab-release.tar.gz` |
| `install.sh` | Installs or updates SafeLab on the server; keeps its settings, uploads and data |
| `import-data.sh` | Replaces the server's data with a copy from the lab computer |

## First time

1. Open ports 22, 80 and 443 on the server and point a name, such as `lab.example.com`, at its address.
2. `bash deploy/make-release.sh`, then copy `safelab-release.tar.gz` to the server.
3. On the server: `tar -xzf safelab-release.tar.gz && sudo bash deploy/install.sh lab.example.com`.
4. On the lab computer make a folder with `database.sql` (`mysqldump --single-transaction <database>`), `app.key` (only
   the `APP_KEY` value from `backend/.env`) and `files/` (a copy of `backend/storage/app`). The key is needed: the bot
   token and AI keys in the database are encrypted with it. The folder is secret; delete it afterwards.
5. On the server: `sudo bash deploy/import-data.sh <folder> --trial`.

`--trial` switches off Telegram and phone notifications in the copy. Two servers with the same bot would
send every alert twice and take the bot's webhook from each other.

## The real move

Stop SafeLab on the lab computer, import again with `--live`, then: Register Webhook in Settings; print the door and
assembly QR codes again; set `serverBaseUrl` in the ESP32 firmware to `https://<name>` and flash it; add email and
Firebase settings to `/var/www/safelab/.env` if they are used, followed by `php artisan optimize`.

## Updating

Repeat steps 2 and 3. The database is backed up every night to `/var/backups/safelab` (7 days) and before each import.
These copies are on the same server; keep one somewhere else too.

## Checked, and not yet

Checked in an Ubuntu 24.04 container: a clean install, running it again, importing a MariaDB copy as a trial, signing in
and opening pages through Caddy, the scheduler and the nightly backup. Not yet checked: a real cloud server, the https
certificate, starting again after a reboot, `--live`, and the ESP32 sending over https.
