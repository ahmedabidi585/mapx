# MAP X — ECU Tuning Platform with MAP X Tokens

MAP X is a Laravel 12 + React 19 platform for ECU calibration orders, backed by an internal **MAP X Tokens** credit system. Customers purchase token packages through verified payment callbacks, reserve tokens when placing an order, and are permanently debited only when the order is completed.

> **Note:** This workspace started empty, so the platform foundation (Laravel API, React SPA, PostgreSQL/Redis/MinIO Docker stack) and the MAP X Tokens feature are delivered together.

## Stack

| Layer | Technology |
| --- | --- |
| API | Laravel 12, PHP 8.2+, Sanctum, PostgreSQL 16 |
| Cache / Queues | Redis 7 |
| Invoice storage | MinIO (S3-compatible), `invoices` filesystem disk |
| Frontend | React 19, TypeScript, Vite, React Router, Lucide icons |
| Local tests | PHPUnit with SQLite `:memory:` (migrations stay PostgreSQL-compatible) |

## Quick start (Docker)

```bash
cp .env.example .env
cp mapx-backend/.env.example mapx-backend/.env
# Generate an APP_KEY into mapx-backend/.env (and copy it into root .env if desired):
cd mapx-backend && php artisan key:generate && cd ..
docker compose up --build
```

- Frontend: http://localhost:5173
- API: http://localhost:8000/api/v1
- Health: http://localhost:8000/up
- MinIO Console: http://localhost:9001

The backend entrypoint waits for PostgreSQL, runs migrations, ensures every user has a wallet, and caches config/routes.

### Demo accounts

Seeded via `php artisan db:seed` (password `password` for all):

| Role | Email | Notes |
| --- | --- | --- |
| Customer | `customer@mapx.tn` | Starts with 120 demo tokens |
| Technician | `technician@mapx.tn` | Can view token costs |
| Admin | `admin@mapx.tn` | Full token management |

## Quick start (local development)

```bash
cd mapx-backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve

cd ../mapx-frontend
npm install
npm run dev
```

Local defaults use SQLite; set `DB_CONNECTION=pgsql` with `DB_HOST=127.0.0.1` to use PostgreSQL. To point the frontend at a non-default backend, set `VITE_API_BASE_URL` and `VITE_API_PROXY` (see `mapx-frontend/.env.example`).

## Test suite

```bash
cd mapx-backend
php artisan test
```

Covers automatic wallet creation, purchase initiation, verified webhook crediting, failed payments, duplicate/replayed webhooks, forged signatures, frontend tampering, insufficient balance, reservation, completion, rejection/release, cancellation, concurrent orders, double deduction, technician RBAC & cost visibility, admin adjustments with audit logs, refunds approval, ledger immutability, dashboard statistics, and CSV export.

## Documentation

- **[docs/MAPX-TOKENS.md](docs/MAPX-TOKENS.md)** — complete design, token lifecycle, database schema, API reference, permissions, security model, and payment provider integration guide.

## Key business rules

- Token quantities are integer units; prices are integer major currency units (TND by default).
- Wallets are created automatically on registration with zero balance (optional configurable registration bonus).
- Tokens are internal credits only: **no transfers, exchange, cash-out, or cryptocurrency**.
- Wallet credits happen **only** after a server-verified payment callback; frontend success flags never credit tokens.
- Every balance mutation writes an immutable ledger row inside a PostgreSQL transaction with `lockForUpdate()` and a unique idempotency key.
- Reserved tokens cannot be spent by other orders; cancellation or rejection releases them; completion permanently debits them.
- Manual balance edits require an administrative reason, produce a `wallet_transactions` entry, and write an `audit_logs` record.
- No automatic refunds of completed orders; exceptional refunds require explicit admin approval.
