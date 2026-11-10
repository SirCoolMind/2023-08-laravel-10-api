# Trackify API (Laravel 13)

The API behind **Trackify**, a personal tracker with four modules:

| Module | What it does | Code |
| --- | --- | --- |
| **Finance** | Accounts, income/expense transactions with receipts, transfers between accounts, daily balances, Excel import, dashboard summary | `packages/finance` |
| **K-pop collection** | Photocards by era and version, with photos, prices and shops | `packages/kpop-collection` |
| **Work projects** | Projects, members, meeting notes (PDF/TXT/MD/CSV) with AI summaries from Google AI Studio (Gemini) | `packages/work-project` |
| **Feedbacks** | Feedback forms for your other websites: a chat-bubble widget, inline form, hosted page, iframe, plain HTML form and REST API, with visitor details for each message | `packages/feedbacks` |

Shared file uploads live in `packages/uploaded-files`. The Vue 3 (Vuexy) frontend is a separate repository (`vue3-front-end`).

Every record is private to the user who created it. Work projects are also visible to their members.

## Requirements

- PHP 8.3 or newer with `gd`, `pdo_mysql` or `pdo_sqlite`, `mbstring` and `zip`
- Composer 2
- MySQL 8, or SQLite for local tries

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan passport:keys
php artisan passport:client --password   # note the client id and secret
php artisan storage:link
```

Then set these in `.env`:

| Variable | Purpose |
| --- | --- |
| `PASSPORT_PASSWORD_CLIENT_ID`, `PASSPORT_PASSWORD_CLIENT_SECRET` | The password-grant client from the step above. `POST /api/login` issues tokens with it. |
| `CORS_ALLOWED_ORIGINS` | Comma-separated SPA origins, e.g. `http://localhost:5173,https://tracker.example.com` |
| `GOOGLE_AI_STUDIO_KEY` | Optional. Enables meeting-note summaries. Without it, notes still upload and are searchable. |
| `GOOGLE_AI_STUDIO_MODEL` | Optional, default `gemini-2.5-flash` |
| `GOOGLE_AI_STUDIO_TIMEOUT` | Optional, seconds, default `60` |
| `PUBLIC_DISK_ROOT`, `LOCAL_DISK_ROOT` | Optional. Move the `public` / `local` disks elsewhere, e.g. for a throwaway demo. |
| `QUEUE_CONNECTION` | Default `sync`. Set `database` (or `redis`) to move balance rebuilds and AI summaries off the request, then run a worker. |
| `BACKUP_NOTIFICATION_EMAIL` | Optional. Where `spatie/laravel-backup` sends its reports. |

Laravel 13 renamed a few variables. `CACHE_STORE` (was `CACHE_DRIVER`) and `DB_URL` (was `DATABASE_URL`) still fall back to the old names. `MAIL_ENCRYPTION` is no longer read. STARTTLS on port 587 is automatic, so set `MAIL_SCHEME=smtps` only for port 465.

Run the scheduler (`php artisan schedule:run` every minute). It rebuilds daily account balances at 01:00 (`finance-balance:daily`) and backs up the database at 01:00 (`backup:run --only-db`, cleaned at 01:30).

### Queue

Two kinds of work go through the queue. With the default `sync` connection they run inside the request. With a real connection, run a worker:

```bash
php artisan queue:work --tries=3
```

- **Account balances.** Every change to a transaction, transfer or Excel import asks for its accounts to be rebuilt from the earliest changed date. Requests for the same account are debounced (3 s, at most 30 s). Only one rebuild runs per account at a time, and an earlier date that arrives during a rebuild is picked up by the next one.
- **Meeting-note summaries.** Uploads return straight away with `summary_status: "pending"`, and the SPA polls until it becomes `done` or `failed`. Timeouts, rate limits (429) and Gemini server errors are retried after 30 s and then 120 s. Other errors fail at once. Regenerating a note that is already queued does nothing.

### Demo data

On `APP_ENV=local`:

```bash
php artisan migrate --seed
```

It is safe on a database that already has data: nothing is wiped or replaced, and running it again only resets the personas below. It refuses to run outside local.

The login page (on a dev build) lists these personas. Click one to sign in. They all use the password **password**:

| Persona | Email | Role |
| --- | --- | --- |
| Hafiz Demo | demo@example.com | Owner of the demo data and projects |
| Kumar Selvam | kumar@example.com | Admin of a project |
| Aisyah Rahman | aisyah@example.com | Manager of the projects |
| Daniel Lim | daniel@example.com | Staff on two projects |
| New User | new@example.com | Fresh user with no data |

The demo user gets six months of finance history, 29 photocards across four eras, and three work projects with members and summarised meeting notes.

The seeder only creates a password-grant client when the configured one is missing, for example after `migrate:fresh`. It then reuses the secret already in `PASSPORT_PASSWORD_CLIENT_SECRET`, so logins keep working.

### Health check

`GET /api/healthz` returns `{"status":"ok"}`, or `503 {"status":"down"}` when the database is unreachable. The login page uses it to show `API offline` or `Service unavailable`. On local it also reports the database state and the personas.

## Upgrading an existing install

This release moves the app from Laravel 10 to **Laravel 13** (PHP 8.3, Passport 13, Laravel Excel 4, Intervention Image 4). After pulling:

```bash
composer install
php artisan migrate
php artisan optimize:clear
```

New migrations in this release:

- **Passport 13 OAuth tables**: `oauth_clients` moves to the new schema (`owner`, `redirect_uris`, `grant_types`). Plain-text client secrets are hashed, and `oauth_personal_access_clients` is dropped. Keep the plain secret in `PASSPORT_PASSWORD_CLIENT_SECRET`, because it can no longer be read back from the database.
- **`wproject_meeting_notes.summary_status`**: notes that already have a summary are marked `done`.

- **`wproject_projects.user_id` and `tasks.user_id`**: projects and tasks now have an owner. Existing rows go to the first user.
- **Finance data repair**:
  - `money_transactions` rows saved with `user_id = 0` get the account owner's id.
  - Transfer legs that were stored in UTC are realigned with their transfer.
  - Balances are rebuilt.
- **K-pop prices**: `bought_price` values of `0` or `1` written by the old form (which never stored the amount) are cleared. Re-enter any prices you care about.

## Tests

```bash
php artisan test
```

The feature tests run on in-memory SQLite and cover:

- per-user isolation
- money handling (cents)
- transactions, transfers and balances
- the Excel import
- the dashboard summaries
- photocards and eras
- projects, members and notes
- tasks and account settings
- the balance and summary queues (on a database queue with a real worker)
- the Passport 13 table upgrade
- feedback websites, the public endpoint, CORS per website, honeypot, rate limit and redirects

CI runs them on every push (`.github/workflows/tests.yml`).

## API overview

All routes need `Authorization: Bearer <token>`, except `POST /api/login`.

| Area | Routes |
| --- | --- |
| Auth | `POST /api/login`, `POST /api/logout`, `GET /api/user` |
| Finance | `api/finance/v1/transaction`, `transfer`, `admin/money-account`, `admin/money-category`, `transaction-excel/*`, `lookup/*` |
| Finance dashboard | `GET api/finance/v2/transaction` (date range feed), `GET api/finance/v2/dashboard/summary?month=YYYY-MM`, `GET api/finance/v2/dashboard/account-balance` |
| K-pop | `api/kpop/v1/admin/kpop-item`, `kpop-era`, `kpop-era-version`, `GET api/kpop/v1/admin/kpop-summary` |
| Work projects | `api/work-project/v1/admin/projects`, `projects/{id}/members`, `projects/{id}/notes`, `notes/{note}/summarize`, `notes/{note}/download`, `notes/search` |
| Feedbacks (owner) | `api/feedbacks/v1/admin/websites`, `websites/{id}/regenerate-key`, `websites/{id}/feedbacks`, `feedbacks/{id}/read`, `feedbacks/{id}/unread` |
| Feedbacks (public, no auth) | `GET api/feedbacks/v1/public/{key}/config`, `POST api/feedbacks/v1/public/{key}`, `GET /feedback/{key}` (hosted form), `GET /js/trackify-feedback.js` (widget) |

Amounts are sent and returned as decimal strings (`"12.50"`) and stored as integer cents. Validation errors use Laravel's usual `422 { message, errors }` shape.

A Postman collection is included: `laravel-10-api.postman_collection.json`.

## Feedbacks module

Each website you add gets a public key (`fbk_…`). Forms on that website send feedback to `POST /api/feedbacks/v1/public/{key}`. The SPA's **Install** tab has copy-ready snippets for every method. The design decisions are in `docs/feedbacks-module-plan.md`.

- **CORS** for the public routes is handled by `PublicFeedbackCors`, not `config/cors.php`. It allows any origin, or only the website's allowed origins when you set them.
- **`user_identifier`** combines what the server sees (IP, user agent parsed into browser, OS and device, language, origin, referer, Cloudflare country) with what the widget sends (page, timezone, screen, viewport, languages, a per-browser visitor id). Client values never overwrite server values.
- **Spam** is limited by a honeypot field (`_hp`), 10 submissions a minute per IP and website, an optional origin allow-list, an on/off switch, and key regeneration.
- **Try it as an external site:** run `python3 -m http.server 8090` in `public/`, then open `http://localhost:8090/feedback-demo.html?key=<key>&api=<APP_URL>`.

## Notes

- K-pop eras and versions are a shared catalog. Any signed-in user can edit them.
