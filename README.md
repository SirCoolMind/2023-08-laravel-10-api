# Trackify API (Laravel 10)

The API behind **Trackify**, a personal tracker with three modules:

| Module | What it does | Code |
| --- | --- | --- |
| **Finance** | Accounts, income/expense transactions with receipts, transfers between accounts, daily balances, Excel import, dashboard summary | `packages/finance` |
| **K-pop collection** | Photocards by era and version, with photos, prices and shops | `packages/kpop-collection` |
| **Work projects** | Projects, members, meeting notes (PDF/TXT/MD/CSV) with AI summaries from Google AI Studio (Gemini) | `packages/work-project` |

Shared file uploads live in `packages/uploaded-files`. The Vue 3 (Vuexy) frontend is a separate repository (`vue3-front-end`).

Every record is private to the user who created it. Work projects are also visible to their members.

## Requirements

- PHP 8.1 or newer (8.3 recommended) with `gd`, `pdo_mysql` or `pdo_sqlite`, `mbstring` and `zip`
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

Run the scheduler (`php artisan schedule:run` every minute). It rebuilds daily account balances at 01:00 (`finance-balance:daily`). Balances are also recalculated after every change, through the queue.

### Demo data

```bash
php artisan migrate:fresh --seeder=DemoSeeder
```

Sign in as **demo@example.com** / **password**. You get:

- six months of finance history (salary, bills, daily spending, monthly transfers)
- 29 photocards across four eras
- three work projects with members and summarised meeting notes

The seeder creates a password-grant client. If `PASSPORT_PASSWORD_CLIENT_ID` and `PASSPORT_PASSWORD_CLIENT_SECRET` are already set, it reuses that secret, so logins keep working after a reseed.

`migrate:fresh` wipes the database. Only run it against a database you can throw away.

## Upgrading an existing install

New migrations in this release (run `php artisan migrate`):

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

Amounts are sent and returned as decimal strings (`"12.50"`) and stored as integer cents. Validation errors use Laravel's usual `422 { message, errors }` shape.

A Postman collection is included: `laravel-10-api.postman_collection.json`.

## Notes

- Laravel 10 is past its security-support window. The `main-laravel-12` branch is the starting point for the upgrade.
- K-pop eras and versions are a shared catalog. Any signed-in user can edit them.
