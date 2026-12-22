# Trackify deployment

Live address: https://trackify.hafizr.com

The app and the API share one address, so there is one DNS record and one certificate. This repo is public, so keep secrets and the server's address out of this file. `$SERVER` below stands for `root@<server address>`; set it first with `SERVER=root@...`.

## Layout on the server

| What | Where |
| --- | --- |
| API code (Laravel) | `/var/www/trackify.hafizr.com/api` |
| Web app (built Vue files) | `/var/www/trackify.hafizr.com/web` |
| Settings and secrets | `/var/www/trackify.hafizr.com/api/.env` (mode 640) |
| Passport keys | `api/storage/oauth-private.key`, `api/storage/oauth-public.key` |
| Uploaded files | `api/storage/app/public` |
| Database backups | `api/storage/app/Trackify` |
| App log | `api/storage/logs/laravel-<date>.log` |
| nginx site | `/etc/nginx/sites-available/trackify.hafizr.com` |
| PHP-FPM pool | `/etc/php/8.5/fpm/pool.d/trackify.conf` (12 MB per file, 40 MB per request) |
| Queue worker | `/etc/supervisor/conf.d/trackify-worker.conf`, log in `/var/log/supervisor/trackify-worker.log` |
| Scheduler | crontab of `www-data`, runs every minute |
| Database | MySQL database `trackify`, user `trackify`, limited to that database |

**Ownership:** files belong to `deploy:www-data`, like vFolio, CakapHafiz and raincheck. PHP, the worker and the scheduler run as `www-data`. Only `storage` and `bootstrap/cache` are writable by the group. Run composer as `deploy`, never as root.

**Routing:** nginx sends only `/api/`, `/files/download/` and `/feedback/` to Laravel. It also serves two files from `api/public`: the widget script and `/feedback-demo.html`, which has a strict content policy because it shares its address with the signed-in app. Everything else is the web app. There is no `/storage` link on purpose: receipts and photos are served only through signed links that expire.

## Automatic deploys

A push to `main` deploys by itself. Work on another branch, then merge it into `main` to go live.

| Repo | What happens |
| --- | --- |
| API (this repo) | Runs the tests, saves the current version, backs up the database, uploads the code, runs migrations, rebuilds the caches and restarts the worker. The API is in maintenance mode for part of that time. |
| `vue3-front-end` | Builds the app and uploads it. |

- **If the tests fail,** nothing is deployed.
- **If a later step of the API deploy fails,** the previous version is put back automatically. Migrations are not undone.
- **To watch a deploy,** open the repo's Actions tab.

The workflow is `.github/workflows/deploy.yml` in each repo, and the API's server steps are in `.github/deploy/remote.sh`. Each repo has three Actions secrets: `DEPLOY_HOST`, `DEPLOY_SSH_KEY` and `DEPLOY_KNOWN_HOSTS`. Each uses its own SSH key for the `deploy` user, listed in `/home/deploy/.ssh/authorized_keys`. The frontend key can only write to the `web` folder. `/etc/sudoers.d/trackify` lets `deploy` run two commands as `www-data`: the database backup and the worker restart.

`VITE_*` values end up in the public JavaScript. Never put a secret in one.

After editing `.env` on the server, rebuild the config cache and restart the worker. Otherwise the old values stay in use:

```bash
ssh "$SERVER" 'cd /var/www/trackify.hafizr.com/api && sudo -u deploy sh -c "umask 002; php artisan config:cache" && sudo -u www-data php artisan queue:restart'
```

## Roll back

The safest way is `git revert` of the bad change on `main`, which deploys again.

To put the last saved API version back at once (the newest five are in `/home/deploy/trackify-releases`), run this from the API repo:

```bash
ssh "$SERVER" 'sudo -u deploy -H bash -s -- rollback /var/www/trackify.hafizr.com/api' < .github/deploy/remote.sh
```

For the frontend, re-run the last good deploy from the Actions tab.

If the update ran a migration, the old code may not match the database. Restore the database backup made just before the deploy.

To take the site offline without deleting anything, remove `/etc/nginx/sites-enabled/trackify.hafizr.com`, run `nginx -t`, then `systemctl reload nginx`.

## Back up and restore the database

A backup runs every day at 01:00, and old ones are cleaned up at 01:30. Each is a zip encrypted with `BACKUP_ARCHIVE_PASSWORD` from the server's `.env`. Keep a copy of that password somewhere other than the server.

The backups are stored on the same server, and they do not include uploaded files. Copy both to your PC now and then:

```bash
rsync -a "$SERVER":/var/www/trackify.hafizr.com/api/storage/app/ ~/trackify-backup/
```

The zips use AES encryption, which plain `unzip` cannot open. On the server, this writes the newest backup to `/tmp/trackify.sql` (use 7-Zip on a PC):

```bash
cd /var/www/trackify.hafizr.com/api && (umask 077; php -r 'require "vendor/autoload.php"; $e=Dotenv\Dotenv::createArrayBacked(getcwd())->load(); $f=glob("storage/app/Trackify/*.zip"); $z=new ZipArchive; $z->open(end($f)); $z->setPassword($e["BACKUP_ARCHIVE_PASSWORD"]); echo $z->getFromIndex(0);' > /tmp/trackify.sql)
```

Load that file into the `trackify` database to restore, then delete it. This replaces the live data, so take a fresh backup first.

## Accounts

Public registration is closed: there is no register endpoint.

Change the owner's password (you are asked to type it, and it is not shown):

```bash
read -rsp "New password: " P && printf %s "$P" | ssh "$SERVER" 'cd /var/www/trackify.hafizr.com/api && sudo -u www-data env HOME=/tmp php artisan tinker --execute="\$u=App\Models\User::find(1); \$u->password=stream_get_contents(STDIN); \$u->save(); echo \"Saved for \".\$u->email;"'; unset P
```

## Certificate

Let's Encrypt, renewed automatically by the certbot timer, like the other sites. Test it with `certbot renew --cert-name trackify.hafizr.com --dry-run`. Without a terminal, certbot waits up to 8 minutes before it starts.
