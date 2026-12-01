# NokshiRong — nokshirong.com

E-commerce for NokshiRong (নকশীরঙ): cosmetics, nakshi kantha, bed sheets, kids' and women's dresses.

- **Storefront + landing pages:** React 19 + Vite + Tailwind 4 (`frontend/`)
- **Backend + Admin:** Laravel 12 + Filament 3 (`backend/`)
- **Database:** MySQL / MariaDB
- **Hosting:** cPanel shared hosting

Project documents (Bengali): [plan.md](plan.md) · [architecture.md](architecture.md) · [database_schema.md](database_schema.md) · [UI.md](UI.md) · [development_history.md](development_history.md) · [chat_history.md](chat_history.md)

## Local setup

Requirements: PHP 8.2+ (`intl`, `pdo_mysql`, `gd`, `zip`, `fileinfo`), Composer, Node 20+, MySQL 8 / MariaDB 10.4+.

```bash
# 1. Backend
cd backend
composer install
cp .env.example .env
php artisan key:generate
# .env-এ DB_* আর ADMIN_EMAIL / ADMIN_PASSWORD দিন
php artisan migrate --seed          # লোকালে ডেমো ক্যাটালগও তৈরি হয়
php artisan storage:link
php artisan serve                   # http://127.0.0.1:8000

# 2. Frontend (dev, hot reload) — API Laravel-এ proxy হয়
cd ../frontend
npm install
npm run dev                         # http://127.0.0.1:5173

# 3. Production build → backend/public/app (Laravel সার্ভ করে, meta tag সহ)
npm run build
```

- Storefront: `/` (English), `/bn` (বাংলা)
- Admin: `/admin` (login with `ADMIN_EMAIL` / `ADMIN_PASSWORD` from `.env`)

## Tests

```bash
cd backend && php artisan test      # needs a `nokshirong_test` database
cd frontend && npx tsc -b && npx oxlint src
```

## Deploy (cPanel)

See [deploy/deploy.md](deploy/deploy.md). Build the upload zip locally with `deploy/build-release.ps1`, then run `php artisan app:live-check` on the server.

## Security

This repository is **public**. Never commit `.env`, passwords, API keys or server details. Secrets for bKash / couriers / SMS / WhatsApp are entered in the admin panel and stored encrypted.
