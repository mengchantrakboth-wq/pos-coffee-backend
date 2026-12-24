# POS System — Backend API

A RESTful **Point of Sale (POS)** backend built with **Laravel 12** and **JWT authentication** (`tymon/jwt-auth`). It exposes an API for managing products, categories, product variants, orders, order items, customers, tables, discounts, payments, recipes/ingredients, and staff accounts with role-based access.

> Status: **Early / in-progress**. Core auth, catalog, variant, and order/order-item flows work end-to-end with role-based access control. A Blade session-auth UI shell (login + dashboard layout) is in place. Several domain modules exist as database tables, models, and controller stubs but are not yet wired to routes.

---

## Table of Contents

1. [Tech Stack](#tech-stack)
2. [Features](#features)
3. [Architecture](#architecture)
4. [Data Model](#data-model)
5. [Authentication & Roles](#authentication--roles)
6. [API Reference](#api-reference)
7. [Getting Started](#getting-started)
8. [Default Accounts & Seed Data](#default-accounts--seed-data)
9. [Current Gaps & Known Issues](#current-gaps--known-issues)
10. [Scaling Roadmap](#scaling-roadmap)
11. [Testing & Code Style](#testing--code-style)

---

## Tech Stack

| Layer | Choice |
|---|---|
| Language | PHP 8.2+ (tested on PHP 8.5) |
| Framework | Laravel 12 |
| Authentication | JWT (`tymon/jwt-auth` v2.3), guard name `api` |
| Database | SQLite by default (`.env.example`), any Laravel-supported DB (MySQL/PostgreSQL) |
| ORM | Eloquent |
| Frontend tooling | Blade views + Vite 6 + Tailwind CSS 4 (CDN fallback when not built) |
| Testing | PHPUnit 11 feature tests (SQLite in-memory; requires `pdo_sqlite`) |
| Formatting | Laravel Pint |

---

## Features

### Implemented and routed

- **JWT Auth (API)**: login, current user (`/me`), token refresh, logout.
- **Blade session auth (web)**: `/login`, `/logout`, `/dashboard` with session guard and CSRF.
- **Role-based access control**: `role` middleware (`role:1,2,4` etc.) on all mutating routes; `admin` middleware on staff registration.
- **Admin-only staff registration**: create new users, restricted to Super Admin / Manager.
- **Categories**: full CRUD, with protection against deleting a category that still has products.
- **Products**: full CRUD, image upload to the `public` disk (`storage/app/public/products`), category + variant + recipe eager loading, `image_url` accessor.
- **Product Variants** (sizes): full CRUD, filter by `product_id`, uniqueness of `size_name` per product, safe delete when referenced by order items (returns `409`).
- **Orders**: list (paginated), create, view, update status/total, delete, filter by status, today's orders.
- **Order Items**: add/update/remove items on an order; automatically recalculates `orders.total_amount` from item subtotals inside a DB transaction with row locks.
- **Consistent API errors**: all `api/*` routes render JSON for auth, validation, 404, and 403 errors regardless of `Accept` header.

### Modeled in DB but not yet routed / implemented

These have migrations and (mostly) Eloquent models, but their controllers are empty scaffolds not registered in `routes/api.php`:

| Module | Controller | Model | Status |
|---|---|---|---|
| Customers | `CustomerController` | `Customer` | Stub only |
| Tables | `TableController` | `Table` (no fields defined yet) | Stub only |
| Discounts | `DiscountController` | `Discount` | Stub only |
| Order Discounts | `OrderDiscountController` | `OrderDiscount` | Stub only |
| Payments | `PaymentController` | `Payment` | Stub only |
| Ingredients | `IngredientController` | `Ingredient` | Stub only |
| Recipe Items | `RecipeItemController` | `RecipeItem` | Stub only |
| Roles | `RoleController` | `Role` | Stub only |

---

## Architecture

```
app/
├── Http/
│   ├── Controllers/
│   │   ├── Web/
│   │   │   ├── AuthController.php        # Blade session login/logout
│   │   │   └── DashboardController.php   # Dashboard stats
│   │   ├── AuthController.php            # JWT login/register/me/refresh/logout
│   │   ├── CategoryController.php        # Category CRUD
│   │   ├── ProductController.php         # Product CRUD + image upload
│   │   ├── ProductVariantController.php  # Variant CRUD
│   │   ├── OrderController.php           # Order lifecycle
│   │   ├── OrderItemController.php       # Order line items + total recalc
│   │   └── *Controller.php               # Empty scaffolds (see table above)
│   └── Middleware/
│       ├── RoleMiddleware.php            # aliased as `role:1,2,...`
│       └── CheckAdminRole.php            # aliased as `admin` (role_id ∈ {1,2})
├── Models/                               # Eloquent models (custom PKs)
└── Providers/

database/
├── migrations/                           # 16 migrations (roles → payments)
├── seeders/                              # RoleSeeder, UserSeeder
└── database.sqlite

resources/views/
├── layouts/app.blade.php                 # Sidebar/header shell
├── auth/login.blade.php                  # Session login page
└── dashboard.blade.php                   # Stats + recent orders

routes/
├── api.php                               # API routes (32 endpoints)
├── web.php                               # Blade routes: /, /login, /logout, /dashboard
└── console.php

bootstrap/app.php                         # Middleware alias: 'admin' => CheckAdminRole
config/auth.php                           # default guard = api (JWT)
```

### Conventions

- **Custom primary keys** on almost every table: `category_id`, `product_id`, `variant_id`, `order_id`, `order_item_id`, `customer_id`, `table_id`, `payment_id`, `discount_id`, `ingredient_id`, `recipe_item_id`, `role_id`, `user_id`.
- **Route model binding** uses the default parameter name (e.g. `{product}`) and public controllers accept the custom key where configured; `OrderController` and `OrderItemController` take raw IDs and look up manually.
- **Password column** is `password_hash`; `User::getAuthPassword()` maps it for JWT auth.
- **Monetary fields** use `decimal(...)` casts (`:2`).
- **Errors** return JSON with `error`/`message`; `config('app.debug')` controls whether internal exception messages are exposed.

---

## Data Model

```mermaid
erDiagram
    ROLES ||--o{ USERS : has
    USERS ||--o{ ORDERS : creates
    CATEGORIES ||--o{ PRODUCTS : contains
    PRODUCTS ||--o{ PRODUCT_VARIANTS : has
    PRODUCTS ||--o{ RECIPE_ITEMS : uses
    INGREDIENTS ||--o{ RECIPE_ITEMS : used_in
    CUSTOMERS ||--o{ ORDERS : places
    TABLES ||--o{ ORDERS : serves
    ORDERS ||--o{ ORDER_ITEMS : contains
    PRODUCT_VARIANTS ||--o{ ORDER_ITEMS : ordered_as
    ORDERS ||--o{ PAYMENTS : paid_by
    ORDERS ||--o{ ORDER_DISCOUNTS : applied
    DISCOUNTS ||--o{ ORDER_DISCOUNTS : applies_to
```

Key constraints:

- `products.category_id` → restrict on delete.
- `product_variants.product_id` → cascade on delete; unique `(product_id, size_name)`.
- `order_items.variant_id` → restrict on delete (deletion blocked if variant is used in orders).
- `order_items.order_id`, `payments.order_id`, `order_discounts.order_id` → cascade on delete.
- `orders.customer_id` / `orders.table_id` → null on delete; `orders.user_id` → restrict on delete.
- `recipe_items` → unique `(product_id, ingredient_id)`; both FKs restrict.

---

## Authentication & Roles

- Default guard: `api` (JWT) for API routes. Blade routes use the `web` session guard (`auth:web`).
- Login with `username` + `password`; receives a bearer token, `token_type`, `expires_in`, and user with role.
- Send token as `Authorization: Bearer <token>`.
- JWT claims include `role_id`.

Seeded roles:

| `role_id` | Role | Notes |
|---|---|---|
| 1 | Super Admin | Full access; can create accounts |
| 2 | Manager | Can create accounts |
| 3 | Cashier | Regular authenticated user |
| 4 | Inventory | Regular authenticated user |

Middleware:
- `admin` (alias of `CheckAdminRole`): allows `role_id` 1 and 2 only (used on `/api/register`).
- `role:1,2,...` (`RoleMiddleware`): allow-list of role ids per route group.

Applied access rules:

| Area | Read | Write | Delete |
|---|---|---|---|
| Products / Categories / Variants | all authenticated | `1,2,4` (Super Admin, Manager, Inventory) | `1,2,4` |
| Orders | all authenticated | `1,2,3` (Super Admin, Manager, Cashier) | `1,2` |
| Order items | all authenticated | `1,2,3` | `1,2,3` |
| Register staff | — | `1,2` | — |

(API error body for denied access: `403 {"message":"Forbidden","error":"..."}`.)

---

## API Reference

Base URL: `{APP_URL}/api`

### Auth

| Method | Endpoint | Auth | Description |
|---|---|---|---|
| POST | `/login` | Public | Login with `username`, `password` → JWT |
| GET | `/me` | Bearer | Current user (with role) |
| POST | `/refresh` | Bearer | Refresh JWT |
| POST | `/logout` | Bearer | Invalidate JWT |
| POST | `/register` | Bearer + admin | Create staff account (`full_name`, `username`, `email`, `phone`, `password`, `password_confirmation`, `role_id`) |

### Categories

| Method | Endpoint | Auth | Description |
|---|---|---|---|
| GET | `/categories` | Bearer | List categories |
| POST | `/categories` | Bearer | Create (`name` unique) |
| GET | `/categories/{category}` | Bearer | Show |
| PUT/PATCH | `/categories/{category}` | Bearer | Update |
| DELETE | `/categories/{category}` | Bearer | Delete (`409` if products exist) |

### Products

| Method | Endpoint | Auth | Description |
|---|---|---|---|
| GET | `/products` | Bearer | List with `categories`, `variants` |
| POST | `/products` | Bearer | Create (multipart for `image`) |
| GET | `/products/{product}` | Bearer | Show with `categories`, `variants`, `recipeItems` |
| PUT/PATCH | `/products/{product}` | Bearer | Update |
| POST | `/products/{product}` | Bearer | Update with image upload (Laravel `_method=PUT` workaround) |
| DELETE | `/products/{product}` | Bearer | Delete (also removes stored image) |

Fields: `name`, `category_id`, `base_price`, `image` (jpg/jpeg/png/webp ≤ 2 MB), `is_active`. Response includes `image_url`.

### Variants

| Method | Endpoint | Auth | Description |
|---|---|---|---|
| GET | `/variants?product_id=` | Bearer | List / filter by product |
| POST | `/variants` | Bearer + roles `1,2,4` | Create (`product_id`, `size_name`, `price_modifier`) |
| GET | `/variants/{variant_id}` | Bearer | Show with product |
| PUT/PATCH | `/variants/{variant_id}` | Bearer + roles `1,2,4` | Update |
| DELETE | `/variants/{variant_id}` | Bearer + roles `1,2,4` | Delete (`409` if used in orders) |

### Orders

| Method | Endpoint | Auth | Description |
|---|---|---|---|
| GET | `/orders` | Bearer | Paginated list (15/page) with customer, user, table, items |
| POST | `/orders` | Bearer | Create (`order_type` ∈ `dine-in`, `takeaway`, `delivery`; `customer_id`, `table_id`, `total_amount`) |
| GET | `/orders/today` | Bearer | Orders created today |
| GET | `/orders/status/{status}` | Bearer | Filter by `order_status` |
| GET | `/orders/{order_id}` | Bearer | Show |
| PUT/PATCH | `/orders/{order_id}` | Bearer | Update `order_status` (`pending`, `preparing`, `ready`, `completed`, `cancelled`) and optional `total_amount` |
| DELETE | `/orders/{order_id}` | Bearer | Delete |

### Order Items

| Method | Endpoint | Auth | Description |
|---|---|---|---|
| GET | `/orders/{order_id}/items` | Bearer | List items with variant |
| POST | `/orders/{order_id}/items` | Bearer | Add item (`variant_id`, `quantity`, `unit_price`); subtotal computed |
| PUT/PATCH | `/orders/{order_id}/items/{item_id}` | Bearer | Update quantity/price; subtotal recomputed |
| DELETE | `/orders/{order_id}/items/{item_id}` | Bearer | Remove item |

Adding/updating/removing items recomputes `orders.total_amount` as the sum of item subtotals.

---

## Getting Started

### Prerequisites

- PHP 8.2+ with extensions required by Laravel (pdo_sqlite/pdo_mysql, mbstring, openssl, fileinfo, etc.)
- Composer 2
- Node.js 18+ (only if you use Vite/Tailwind)

### Installation

```bash
# 1. Install PHP dependencies
composer install

# 2. Environment
cp .env.example .env
php artisan key:generate
php artisan jwt:secret

# 3. Configure database (SQLite by default)
touch database/database.sqlite
# For MySQL/Postgres, edit DB_* in .env

# 4. Run migrations + seed roles/admin
php artisan migrate --seed

# 5. Expose uploaded product images
php artisan storage:link

# 6. Start the server
php artisan serve
# API available at http://localhost:8000/api
# Blade UI available at http://localhost:8000/login
```

> The Blade UI serves `@vite` assets when `public/build` or `public/hot` exists (run `npm run build` / `npm run dev`). Otherwise it falls back to the Tailwind CDN so the pages work without a frontend build.

### Web routes (session auth)

| Method | Route | Description |
|---|---|---|
| GET | `/` | Redirect to `/dashboard` or `/login` |
| GET | `/login` | Login form (guest) |
| POST | `/login` | Authenticate by `username` + `password` (session) |
| POST | `/logout` | End session |
| GET | `/dashboard` | Dashboard (requires session login) |

Optional frontend dev server:

```bash
npm install
npm run dev
# or run everything together:
composer dev
```

---

## Default Accounts & Seed Data

`DatabaseSeeder` runs `RoleSeeder` (4 roles) and `UserSeeder` (1 super admin):

| Username | Password | Role |
|---|---|---|
| `admin` | `123456` | Super Admin (`role_id = 1`) |

> Change this password immediately outside local development.

Seed data is minimal: no categories, products, tables, or customers are seeded. Create them through the API (or extend the seeders).

---

## Current Gaps & Known Issues

Fixed in Week 1 (see git history):
- Variants routes now require `auth:api` and write roles `1,2,4`.
- Role middleware applied to catalog/order mutations; duplicate `AdminMiddleware` removed.
- Order item writes + total recalculation run inside DB transactions with row locks.
- `api/*` always renders JSON errors (`message` + `errors`).
- Stray committed file removed; `.gitignore` cleaned.
- Model route keys fixed (`getRouteKeyName` uses custom PKs like `product_id`).
- Blade session login/layout/dashboard added; feature tests added.

Still open:
1. **Unwired domain modules.** Customers, tables, discounts, order-discounts, payments, ingredients, recipe items, and roles have tables/models but no routes or controller logic.
2. **Model/inventory gaps.** `Order` has no `discounts()`/`payments()`/`orderDiscounts()` relations; `OrderDiscount` and `Table` models are empty shells; `ProductVariant` lacks `decimal:2` casts and `orderItems()`.
3. **Order creation trust boundary.** `OrderController@store` falls back to `customer_id = 1` / `user_id = 1` and accepts a client-supplied `total_amount` (later overwritten by item sums). Consider creating an empty order and deriving totals server-side.
4. **Order status transitions are unguarded** (any status → any status allowed; no payment check before `completed`).
5. **No stock/recipe integration.** Order creation does not deduct ingredient stock or block overselling.
6. **No payments or discounts flow** despite schema (`bakong_transaction_id` hint, no gateway/idempotency).
7. **No per-user order scoping** — Cashier sees all orders; no shift/branch scoping.
8. **Schema quirk.** `order_discounts` declares both `order_discount_id` PK and composite PK `(order_id, discount_id)` — redundant/conflicting.
9. **Blade UI is only a shell** — nav items are placeholders; no CRUD/POS pages yet.
10. **Tests require `pdo_sqlite` by default.** `phpunit.xml` uses SQLite `:memory:`; install `php-sqlite3` (and `php-gd` for future image tests) to run `php artisan test` as-is. The suite also passes against Postgres via env overrides (`DB_CONNECTION=pgsql ...`). On PHP 8.5 each test reports a harmless deprecation warning from `PDO::MYSQL_ATTR_SSL_CA` in Laravel's DB config.

## Scaling Roadmap

A phased plan to grow the current scope into a production POS backend. Each phase builds on what exists and is ordered by dependency and risk.

### Phase 0 — Harden what exists (1–2 weeks) — mostly done ✅

- [x] Move `/variants` behind `auth:api`; restrict writes to roles `1,2,4`.
- [x] Enforce role → permission matrix via `role` middleware.
- [x] Consolidate `AdminMiddleware` / `CheckAdminRole`.
- [x] Remove stray files; fix `.gitignore`.
- [x] Standardize JSON error format (`shouldRenderJsonWhen` for `api/*`).
- [x] Wrap order item mutations + total recalculation in DB transactions with row locks.
- [x] Add feature tests for auth, categories, products, variants, orders, order items, web auth.
- [x] Run the test suite — 50 tests / 240 assertions passing (verified against Postgres 17; SQLite default works where `pdo_sqlite` is installed).
- [x] Add Blade session auth + layout/login/dashboard shell.

### Phase 1 — Complete core POS flows

- [ ] **Customers module**: CRUD, phone search, loyalty points accrual/redemption on completed orders.
- [ ] **Tables module**: CRUD, status (`available`/`occupied`/`reserved`), link table occupancy to active dine-in orders.
- [ ] **Payments**: create/list payments per order, support methods (cash, KHQR/Bakong, card), mark order `completed` only when paid in full, store gateway transaction IDs, add idempotency keys, verify with `total_amount` and refund/void flow.
- [ ] **Discounts**: CRUD, percentage vs fixed type, apply/remove discounts on orders (`order_discounts`), compute discounted totals, enforce validity windows and caps.
- [ ] **Discount/payment-aware order total**: replace simple `sum(subtotal)` with subtotal − discounts + tax/service charge.
- [ ] **Order lifecycle**: explicit status transition rules, kitchen/status timestamps, cancel reason.

### Phase 2 — Inventory & recipes

- [ ] **Ingredients**: CRUD, stock adjustments (purchase, waste, count), units, reorder-level alerts.
- [ ] **Recipes**: assign ingredients + quantities per product; expose `recipeItems` on product.
- [ ] **Auto-deduct stock** when an order is confirmed/prepared (and restore on cancel/refund) inside a transaction; prevent overselling.
- [ ] Stock movement ledger (`stock_movements` table) for auditability.
- [ ] Low-stock notifications/queue jobs.

### Phase 3 — Multi-tenant / multi-branch scale

- [ ] Add `branches` (or stores/outlets) and attach users, tables, products, ingredients, orders to a branch.
- [ ] Scope every query by branch via global scopes / middleware; add branch switching for managers.
- [ ] Inventory per branch (ingredient stock keyed by branch).
- [ ] Per-role, per-branch authorization policies and tests.

### Phase 4 — Reliability, performance, and operations

- [ ] Paginate/filter/sort all list endpoints consistently (`?page`, `?per_page`, `?search`, `?sort`); cap `per_page`.
- [ ] API Resources for stable response contracts and attribute hiding.
- [ ] Cache read-heavy catalogs (categories/products/variants) with invalidation on writes.
- [ ] Database indexes on FKs, `orders.order_date`, `orders.order_status`, `orders.user_id`, phone lookups.
- [ ] Optimistic locking or row locks for stock and payment updates.
- [ ] Queue jobs for receipts, reports, notifications, Bakong reconciliation.
- [ ] Rate limiting (`throttle`) on login/register and API endpoints.
- [ ] Observability: structured logs, request IDs, health checks, Sentry/OpenTelemetry.
- [ ] OpenAPI/Swagger documentation generated from routes/requests.

### Phase 5 — Reporting & integrations

- [ ] Daily sales, product mix, cashier shift, tax, and inventory reports.
- [ ] Shift/cash-drawer sessions (open/close, expected vs counted cash).
- [ ] Receipt/printing integration (PDF/email/thermal).
- [ ] Bakong/KHQR payment integration with webhook verification and reconciliation.
- [ ] Import/export (CSV) for products, customers, ingredients.
- [ ] Webhooks/events for order status changes for kitchen displays or loyalty apps.

### Scaling engineering practices

- **CI/CD**: run `php artisan test`, `pint --test`, and migrations on every PR; deploy via containers or Laravel Cloud/Forge.
- **Environment parity**: use MySQL/PostgreSQL in staging/production, not SQLite; store product images on S3-compatible storage.
- **API versioning**: prefix future breaking changes (`/api/v2` or `Accept` versioning) before external clients depend on it.
- **Branching/commits**: feature branches + small PRs with tests; keep commit history focused per module.
- **Secrets & config**: `.env` per environment, never committed; rotate JWT secret intentionally (invalidates all tokens).

---

## Testing & Code Style

```bash
# Run test suite (uses SQLite :memory:, requires PHP pdo_sqlite extension)
php artisan test

# Format code (Laravel Pint)
vendor/bin/pint
```

Implemented suites in `tests/Feature`:
- `AuthTest` — JWT login/refresh/logout/me, admin-only registration.
- `CategoryTest` — CRUD, auth, role checks, validation envelope, delete guard.
- `ProductTest` — auth, catalog write roles, CRUD, relation loading.
- `ProductVariantTest` — auth enforced, CRUD, duplicate size, role checks, in-use delete guard.
- `OrderTest` — create/list/show/update/today/status, role restrictions, validation.
- `OrderItemTest` — subtotal + order total recalculation on add/update/delete, validation.
- `WebAuthTest` — Blade login/logout/session guards/dashboard access.

Note: `phpunit.xml` sets `APP_KEY`, `JWT_SECRET`, and SQLite `:memory:`. If your PHP lacks `pdo_sqlite`, either install `php-sqlite3` or override the DB env vars, e.g.:

```bash
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 DB_DATABASE=pos_test \
DB_USERNAME=postgres DB_PASSWORD=secret php artisan test
```

Result at end of Week 1: **50 tests, 240 assertions, all passing** (PHP 8.5 emits a harmless `PDO::MYSQL_ATTR_SSL_CA` deprecation notice per test).

---

## License

This project is based on the Laravel framework (MIT). Add your own license before distributing.
