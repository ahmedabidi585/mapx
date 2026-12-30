# MAP X Tokens — Technical Specification

## 1. Overview

MAP X Tokens are internal, indivisible integer credits used to pay for ECU calibration services. They are **not** currency, cryptocurrency, vouchers transferable between users, or cash-out balances.

```
Customer registers ──▶ Wallet auto-created (0 tokens)
        │
        ▼
Buy package ──▶ PENDING purchase ──▶ Hosted checkout
                                        │
                                        ▼
                            Signed server-side webhook
                                        │
                     ┌──────────────────┴──────────────────┐
                     ▼                                     ▼
               SUCCESSFUL                                FAILED
        creditAvailable() + PURCHASE row          status = FAILED
        + invoice + TokensCredited                + TokenPurchaseFailed
                     │
                     ▼
Place order ──▶ Backend computes token_cost
                lockForUpdate(wallet)
                balance -= cost; reserved_balance += cost
                RESERVATION row + order PENDING / RESERVED
                     │
        ┌────────────┼────────────────┬─────────────────┐
        ▼            ▼                ▼                 ▼
   ASSIGNED      COMPLETED        REJECTED          CANCELLED
   (still       reserved -= cost  releaseReserved  releaseReserved
    reserved)   balance unchanged  (balance += cost)(balance += cost)
               total_spent += cost
               DEBIT row
```

## 2. Configuration (`mapx-backend/config/tokens.php`)

| Key | Default | Purpose |
| --- | --- | --- |
| `MAPX_CURRENCY` | `TND` | Package/invoice currency |
| `MAPX_REGISTRATION_BONUS_ENABLED` | `false` | Optional welcome bonus |
| `MAPX_REGISTRATION_BONUS_TOKENS` | `0` | Bonus amount when enabled |
| `MAPX_TOKEN_EXPIRATION_ENABLED` | `false` | Token expiry disabled by default |
| `MAPX_TOKEN_EXPIRATION_DAYS` | `365` | Expiry window if enabled |
| `MAPX_CANCELLATION_WINDOW_HOURS` | `24` | Customer self-cancellation window for processing orders |
| `MAPX_PAYMENT_PROVIDER` | `mock` | `mock`, `tunisia`, or `international` |
| `MAPX_PAYMENT_WEBHOOK_SECRET` | dev secret | HMAC-SHA256 webhook signing key |
| `MAPX_FRONTEND_URL` | `http://localhost:5173` | Checkout redirect base URL |

Seeded packages: Starter (50 TND → 50), Basic (100 → 100 + 10 bonus), Pro (200 → 200 + 40 bonus), Business (500 → 500 + 150 bonus).
Seeded services: Stage 1 = 20, Stage 2 = 35, Stage 3 = 50, Custom Service = 25 (admin-customizable; custom quotations can define any integer price).

## 3. Data Model

### `wallets`
`user_id` (unique FK), `balance` (available, >= 0), `reserved_balance` (>= 0), `total_purchased`, `total_spent`, `tokens_expires_at` (nullable), timestamps. PostgreSQL CHECK constraints enforce non-negative balances and counters.

### `token_packages`
`name`, `description`, `price`, `token_amount`, `bonus_tokens`, `currency`, `is_active`. Credited tokens = `token_amount + bonus_tokens`. Deleting a package disables it so historical purchases remain intact.

### `wallet_transactions` (immutable ledger)
`wallet_id`, `type`, `amount` (signed integer), `balance_before`, `balance_after`, `reserved_before`, `reserved_after`, `description`, `reference_type`/`reference_id` (morph map: `token_purchase`, `order`, `wallet`), `idempotency_key` (unique), `performed_by`, `created_at`. No `updated_at`; `WalletTransaction::update()`/`delete()` throw `LogicException`; a PostgreSQL trigger additionally blocks UPDATE/DELETE.

| Type | Signed `amount` | Effect |
| --- | --- | --- |
| `PURCHASE` | `+N` | `balance += N` |
| `RESERVATION` | `-N` | `balance -= N`, `reserved_balance += N` |
| `DEBIT` | `-N` | `reserved_balance -= N`, `total_spent += N`, available unchanged |
| `RELEASE` | `+N` | `reserved_balance -= N`, `balance += N` |
| `REFUND` | `+N` | `balance += N` (admin only, exceptional) |
| `ADMIN_CREDIT` | `+N` | `balance += N` (admin only) |
| `ADMIN_DEBIT` | `-N` | `balance -= N` (admin only) |
| `BONUS` | `+N` | `balance += N` (registration bonus or admin award) |

### `token_purchases` & `invoices`
Canonical server-generated `payment_reference` (`MX-PAY-…`) is unique across all providers. `idempotency_key` unique. `status` ∈ `PENDING`, `SUCCEEDED`, `FAILED`. Invoices are issued once per successful purchase, stored as PDF on the `invoices` disk (MinIO in Docker, local in dev), with `invoice_number` (`MX-INV-YYYY-XXXXXX`).

### `orders` & `custom_quotations`
Orders store `token_cost` (backend-computed, never client-supplied), `reserved_tokens`, `status` (`PENDING`, `ASSIGNED`, `PROCESSING`, `COMPLETED`, `REJECTED`, `CANCELLED`), `payment_status` (`RESERVED`, `DEBITED`, `RELEASED`), and `idempotency_key` (unique). `custom_quotations` hold admin-defined token prices for bespoke jobs.

### `audit_logs` & `payment_webhook_events`
Every manual wallet adjustment, service price change, package change, quotation, and CSV export creates an `audit_logs` row with actor, action, subject, reason, and metadata. `payment_webhook_events.event_id` is unique and guards against replayed provider callbacks.

## 4. Architecture

Financial rules live in services; controllers remain thin HTTP adapters.

| Class | Responsibility |
| --- | --- |
| `App\Services\WalletService` | Locked wallet mutations, idempotency, creation, admin adjustments + audit |
| `App\Services\TokenPurchaseService` | Checkout initiation, sole webhook credit path, mock simulation |
| `App\Services\TokenReservationService` | Backend quote/cost, reservation, assignment, processing, completion, rejection, cancellation |
| `App\Services\TokenPackageService` | Package CRUD and activation |
| `App\Services\AdminTokenReportService` | Admin stats, filters, CSV streaming export |
| `App\Services\Invoices\InvoiceService` + `InvoicePdfGenerator` | Invoice issuance and dependency-free PDF generation |
| `App\Contracts\PaymentProviderInterface` | Provider contract (`createCheckout`, `verifyWebhook`, `parseWebhook`, `signPayload`) |
| `App\Services\Payments\MockPaymentProvider` | Dev-only hosted simulation, signed webhooks through the same handler |
| `App\Services\Payments\TunisianPaymentProvider` | Adapter scaffold for Tunisian card/online providers |
| `App\Services\Payments\InternationalPaymentProvider` | Adapter scaffold for international gateways |
| `App\Services\Payments\PaymentProviderManager` | Driver resolution from `config('tokens.payment_provider')` |
| `App\Policies\WalletTransactionPolicy`, `WalletPolicy`, `TokenPurchasePolicy`, `TokenPackagePolicy`, `OrderPolicy` | Authorization rules |

User registration triggers `WalletService::createForUser()` via `User::created` in `AppServiceProvider`. `php artisan mapx:ensure-wallets` backfills any pre-existing users.

### Idempotency keys
`registration-bonus:{user_id}`, `purchase:{purchase_id}`, `order-reserve:{order_id}`, `order-complete:{order_id}`, `order-release:{order_id}`, `admin-adjust:{idempotency_key}`. Each ledger insert is atomic with its wallet update inside `DB::transaction()` + `lockForUpdate()`; duplicate keys are detected and return the existing result without re-applying the mutation.

## 5. API Reference

Base URL: `/api/v1`. All endpoints except `/auth/register`, `/auth/login`, and `/payments/webhook` require `Authorization: Bearer <sanctum-token>` and role authorization.

### Public / Auth
| Method | Path | Notes |
| --- | --- | --- |
| POST | `/auth/register` | Creates customer + wallet |
| POST | `/auth/login` | Returns token, user, wallet |
| POST | `/payments/webhook` | HMAC-SHA256 verified (`X-MAPX-Signature`), no session |

### Customer Wallet & Packages
| Method | Path | Notes |
| --- | --- | --- |
| GET | `/wallet` | balance, reserved_balance, total_purchased, total_spent |
| GET | `/wallet/transactions` | Filter: `type`, `date_from`, `date_to`, `per_page` |
| GET | `/token-packages` | Active packages with `total_tokens` |
| GET | `/services` | Active services with `token_price` |
| GET | `/token-purchases` | Purchase history |
| POST | `/token-purchases` | `token_package_id`, `idempotency_key` → `PENDING` + `checkout_url` |
| GET | `/token-purchases/{purchase}` | Own purchase only |
| GET | `/token-purchases/{purchase}/invoice` | PDF download; owner or admin |
| POST | `/token-purchases/{purchase}/mock-complete` | Dev only; `success` boolean; routes through signed webhook |

### Orders
| Method | Path | Notes |
| --- | --- | --- |
| POST | `/orders/quote` | Backend cost, available, estimated remaining, sufficient |
| POST | `/orders` | Reserves tokens; `service_id` or `custom_quotation_id`, `idempotency_key` |
| GET | `/orders` | Customer sees own; technician sees assigned; admin sees all |
| GET | `/orders/{order}` | Cost hidden from technicians without `can_view_token_cost` |
| POST | `/orders/{order}/assign` | Admin assigns technician |
| POST | `/orders/{order}/start-processing` | Assigned technician or admin |
| POST | `/orders/{order}/complete` | Permanent debit (once) |
| POST | `/orders/{order}/reject` | Admin; `reason`; releases tokens |
| POST | `/orders/{order}/cancel` | Customer (within window) or admin; releases tokens |
| POST | `/orders/{order}/request-information` | Technician/admin notifies customer |

### Admin (`role:admin` middleware)
| Method | Path | Notes |
| --- | --- | --- |
| GET | `/admin/dashboard` | Stats, pending payments, recent transactions, audit logs |
| GET | `/admin/wallets` | Search by user name/email |
| GET | `/admin/wallets/{wallet}` | Wallet + transaction history |
| POST | `/admin/wallets/{wallet}/adjust` | `type`, `amount`, `reason` (min 5), optional `approved` → ledger + audit |
| GET/POST | `/admin/token-packages` | List / create |
| PUT/DELETE | `/admin/token-packages/{package}` | Update / disable |
| GET | `/admin/token-transactions` | Filters: `type`, `wallet_id`, `user_id`, `date_from`, `date_to`, `search`, `format=csv` |
| GET | `/admin/pending-payments` | PENDING purchases |
| GET/POST | `/admin/services` | List / create |
| PUT | `/admin/services/{service}` | Edit `token_price`, `is_active`, etc. (audited) |
| POST | `/admin/quotations` | Admin-defined custom token price for a customer |
| GET | `/admin/audit-logs` | Audit trail |

Errors from domain exceptions return JSON (422 insufficient balance / invalid state, 401 invalid webhook signature, 409 state conflict, 403 unauthorized).

## 6. Permissions Matrix

| Capability | Customer | Technician | Admin |
| --- | :---: | :---: | :---: |
| View own wallet & transactions | ✅ | ✅ (own) | ✅ (all) |
| Buy token packages | ✅ | ❌ | ❌ |
| Place token-reserved orders | ✅ | ❌ | ❌ |
| View assigned orders | ❌ | ✅ | ✅ (all) |
| See token cost on orders | ✅ | ⚙️ `can_view_token_cost` | ✅ |
| Process / complete / request info | ❌ | ✅ (assigned) | ✅ |
| Reject / assign orders | ❌ | ❌ | ✅ |
| Manage packages, prices, quotations | ❌ | ❌ | ✅ |
| Manual wallet credit/debit/bonus/refund | ❌ | ❌ | ✅ (reason + audit) |
| Export transactions CSV | ❌ | ❌ | ✅ (audited) |

Technicians never receive purchase, wallet-adjustment, package, or pricing endpoints.

## 7. Payment Provider Integration

`PaymentProviderInterface` isolates checkout creation, signature verification, and webhook parsing. To activate a real provider:

1. Implement `createCheckout()` against the licensed provider's API, returning `PaymentSession(paymentReference, checkoutUrl, metadata)` where `paymentReference` is the canonical `MX-PAY-…` value.
2. Implement `verifyWebhook()` using the provider's documented signature scheme (HMAC over raw body or provider-specific verification endpoint). **Never trust query parameters, redirect URLs, or client-reported status.**
3. Implement `parseWebhook()` returning `PaymentWebhookResult` with a stable `eventId`, `paymentReference`, and `PaymentResultStatus` (`SUCCESSFUL`, `FAILED`, `PENDING`).
4. Set `MAPX_PAYMENT_PROVIDER=tunisia` (or `international`) and configure credentials, webhook secret, and the provider's callback URL to `POST /api/v1/payments/webhook`.
5. Ensure the provider is licensed for Tunisian card/international payments and complies with applicable commerce, invoicing, and data-protection regulations. The bundled adapters are scaffolds — they are not certified gateway SDKs.

`MockPaymentProvider` exists for development only: its checkout page calls `/token-purchases/{id}/mock-complete`, which constructs a legitimately HMAC-signed payload and passes it through `TokenPurchaseService::handleWebhook()`. The mock path is disabled unless `MAPX_PAYMENT_PROVIDER=mock`.

## 8. Frontend Structure (`mapx-frontend`)

MAP X white/red visual identity with a custom red hexagon `TokenIcon`.

- `src/components/Layout.tsx` — persistent nav with prominent token balance pill in the top bar.
- `src/pages/WalletPage.tsx` — credit balance card, package cards, purchase history with invoice downloads, transaction type filters.
- `src/pages/MockCheckoutPage.tsx` — sandbox provider screen; never credits tokens locally.
- `src/pages/OrderWizardPage.tsx` — service selection, live backend quote (cost / available / estimated remaining), submit disabled and **Buy Tokens** CTA when insufficient.
- `src/pages/OrdersPage.tsx` — status tracking and role-appropriate actions.
- `src/pages/AdminDashboardPage.tsx` — KPI stats, package CRUD, service prices, wallet search & adjustments, ledger with CSV export, audit log.
- `src/pages/TechnicianPage.tsx` — assigned queue, processing/completion/info requests, conditional cost display.

## 9. Business & Compliance Constraints

- No negative balances: enforced by service checks, PostgreSQL CHECK constraints, and unique locked transactions.
- No double spending of reserved tokens: reservation reduces `balance` immediately and increases `reserved_balance`.
- No transfers, peer-to-peer exchange, conversion, or cash-out of tokens.
- Token expiration is off by default; enabling it is a configurable policy, not an automatic silent debit.
- No automatic refunds for completed orders; exceptional refunds require admin approval (`approved: true`), a reason, and an audit record.
- Ledger rows are immutable; corrections are made only via compensating transactions.
