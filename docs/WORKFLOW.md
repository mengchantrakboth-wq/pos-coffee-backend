# POS System — Workflow Analysis

This document maps **how the system works today**, **how it will work after scaling**, and the **decisions to confirm before building the Blade UI**. It is meant as a planning reference, not a spec of finished code.

> Status legend: ✅ implemented · ⚠️ partially implemented · ❌ not implemented

---

## 1. System Overview

```
┌──────────────────────┐        ┌──────────────────────────┐
│  Client (API consumer)│ ─────► │  Laravel 12 API           │
│  (Postman / future    │  JWT   │  routes/api.php           │
│   Blade UI / mobile)  │        │  auth:api guard (JWT)     │
└──────────────────────┘        │  Controllers → Models     │
                                 │  → SQLite / MySQL         │
                                 └──────────────────────────┘
```

- API-first backend. **No Blade UI exists yet** (`resources/views` only has the default `welcome.blade.php`).
- Default auth guard is `api` (JWT). There is no session/web login flow.
- Database: SQLite out of the box; 16 migrations; seeders create roles + one admin.

---

## 2. Current Request Lifecycle

### 2.1 Standard authenticated API request

```
Client
  │  POST /api/orders  (Authorization: Bearer <jwt>)
  ▼
routes/api.php
  │  middleware: auth:api
  ▼
tymon/jwt-auth (Tymon\JWTAuth)
  │  decode token → App\Models\User (JWT identity = user_id)
  ▼
OrderController@store
  │  validate request
  │  DB write via Eloquent
  ▼
JSON response (201)
```

### 2.2 Route map (32 routes)

| Group | Auth | Controller | Scope |
|---|---|---|---|
| `POST /login` | Public | `AuthController@login` | JWT auth |
| `/me`, `/refresh`, `/logout` | `auth:api` | `AuthController` | JWT session |
| `/orders*` | `auth:api` | `OrderController` | Orders |
| `/orders/{id}/items*` | `auth:api` | `OrderItemController` | Line items |
| `/products*` | `auth:api` | `ProductController` | Catalog |
| `/categories*` | `auth:api` | `CategoryController` | Catalog |
| `/variants*` | `auth:api` (writes `role:1,2,4`) ✅ | `ProductVariantController` | Catalog |
| `POST /register` | `auth:api` + `admin` | `AuthController@register` | Admin only |

Middleware aliases: `admin` → `CheckAdminRole` (role 1/2), `role` → `RoleMiddleware` (allow-list). Duplicate `AdminMiddleware` removed. ✅

---

## 3. Implemented Business Workflows ✅/⚠️

### 3.1 Login & token lifecycle ✅

```
POST /api/login {username, password}
  → validate
  → JWTAuth::attempt(credentials)          (User::getAuthPassword() → password_hash)
  → 200 { token, token_type: bearer, expires_in, user (with role) }
  → invalid credentials: 401
```

- `GET /me` → current user with `role` loaded.
- `POST /refresh` → new token (old one invalidated).
- `POST /logout` → token invalidated.
- JWT custom claim: `role_id`.

### 3.2 Register staff ⚠️ (admin only)

```
POST /api/register  (Bearer + role_id ∈ {1,2})
  → validate full_name, username, email, phone, password_confirmed, role_id
  → User::create with Hash::make(password) → password_hash
  → 201 { user }
  → 403 if caller role not 1/2, 422 on validation
```

Gap: only this endpoint checks role; all other mutations are open to any logged-in role.

### 3.3 Product catalog workflow ✅

```
Category: create → name unique; delete blocked (409) if products exist
Product:  create → optional image stored at storage/app/public/products
          response appends image_url
          show loads categories + variants + recipeItems
          update → replaces image (deletes old file)
          delete → deletes image file too
Variant:  create → unique (product_id, size_name)
          delete → 409 if referenced by order_items (restrictOnDelete)
```

### 3.4 Order workflow (current) ⚠️

```
1. POST /api/orders
   {customer_id?, table_id?, order_type, total_amount}
   → user_id = auth('api')->id() ?? 1
   → customer_id = provided ?? 1            (⚠️ silent fallback)
   → order_status = 'pending', order_date = now()
   → 201 { order }

2. POST /api/orders/{id}/items
   {variant_id, quantity, unit_price}
   → subtotal = quantity × unit_price
   → recompute orders.total_amount = SUM(subtotal)   (overwrites step 1 total)

3. PUT /api/orders/{id}/items/{item_id}   → update qty/price, recompute total
4. DELETE /api/orders/{id}/items/{item_id} → delete, recompute total

5. PUT /api/orders/{id}
   {order_status: pending|preparing|ready|completed|cancelled, total_amount?}
   → no transition rules enforced

6. GET /api/orders               → paginated 15
   GET /api/orders/today         → order_date between today/tomorrow
   GET /api/orders/status/{s}    → filter by status
```

Gaps: no discounts/tax, no payment check on completion, no stock deduction, no transaction around item+total updates, total can be overwritten client-side at creation.

### 3.5 Discount / Payment / Inventory workflows ❌ (schema exists)

- `discounts`, `order_discounts`, `payments` tables + models exist.
- `ingredients`, `recipe_items` tables + models exist.
- **No routes, no controller logic, no relationships on `Order`.**
- `OrderDiscount` and `Table` models are empty shells.

### 3.6 Role/permission workflow ⚠️

```
role_id 1 = Super Admin   → all, can create accounts
role_id 2 = Manager       → all, can create accounts
role_id 3 = Cashier       → currently same API access as admin (except /register)
role_id 4 = Inventory     → currently same API access as admin (except /register)
```

Enforced via `admin` (`/register`) and `role:...` route groups. ✅

---

## 4. Planned Workflows

### 4.1 Target permission matrix (to confirm)

| Resource | Super Admin | Manager | Cashier | Inventory |
|---|---|---|---|---|
| Auth (login/me/refresh/logout) | ✅ | ✅ | ✅ | ✅ |
| Register staff | ✅ | ✅ | ❌ | ❌ |
| Roles list | ✅ | ✅ | ❌ | ❌ |
| Categories read | ✅ | ✅ | ✅ | ✅ |
| Categories write | ✅ | ✅ | ❌ | ✅ |
| Products/variants read | ✅ | ✅ | ✅ | ✅ |
| Products/variants write | ✅ | ✅ | ❌ | ✅ |
| Ingredients/recipes read/write | ✅ | ✅ | ❌ | ✅ |
| Orders create/update items/status | ✅ | ✅ | ✅ | ❌ |
| Orders delete | ✅ | ✅ | ❌ | ❌ |
| Orders list (all) | ✅ | ✅ | own/current shift only | ❌ |
| Customers read/write | ✅ | ✅ | ✅ | ❌ |
| Tables read/write | ✅ | ✅ | ✅ (status) | ❌ |
| Discounts read | ✅ | ✅ | ✅ | ❌ |
| Discounts write | ✅ | ✅ | ❌ | ❌ |
| Payments create/read | ✅ | ✅ | ✅ | ❌ |
| Users/roles manage | ✅ | read only | ❌ | ❌ |

### 4.2 Blade UI authentication approach ✅ implemented (Week 1)

**Two auth layers**: web session guard for Blade + JWT `api` guard for API. `web/AuthController`, `layouts/app.blade.php`, `auth/login.blade.php`, `dashboard.blade.php`, and `/login`, `/logout`, `/dashboard` routes are in place. Shared service extraction is still pending.

```
Browser (Blade)
  │ form POST /login (web guard, session cookie, CSRF)
  ▼
routes/web.php  → Web\AuthController (session)
  │  auth middleware (session guard)
  ▼
Web controllers (Blade pages)
  │  call shared Services (OrderService, ProductService, ...)
  ▼
Eloquent models → DB

API clients (mobile/Postman)
  │  POST /api/login (JWT)
  ▼
routes/api.php → Api controllers (existing)
  │  call same Services
  ▼
Eloquent models → DB
```

Key point: **do not put JWT in Blade cookies**. Add a session-based `web` guard for Blade and keep the `api` JWT guard for API consumers. Extract shared logic into service/action classes so both layers stay consistent.

Planned new files (not yet created):

```
app/Services/            # OrderService, InventoryService, PaymentService, ...
app/Http/Controllers/Web/ # Blade page controllers
resources/views/
  layouts/app.blade.php   # sidebar + header
  auth/login.blade.php
  dashboard.blade.php
  products/…  categories/…  orders/…  pos/…  customers/…  tables/…
  discounts/…  payments/…  ingredients/…  recipes/…  users/…
routes/web.php             # session-protected Blade routes
```

### 4.3 Planned POS order flow (Blade)

```
Cashier opens POS screen
  → loads active categories + products + variants
  → selects table (dine-in) or takeaway/customer
  → adds variants to cart (client-side JS: qty, price = base_price + price_modifier)
  → POST create order (server recomputes totals, ignores client total)
  → for each cart line: POST /orders/{id}/items
  → order appears on kitchen/status board
  → apply discount (order_discounts)  [Phase 1]
  → record payment (payments)         [Phase 1]
  → when paid in full → status auto-updates to completed
  → recipe ingredients deducted from stock [Phase 2]
```

### 4.4 Planned payment flow ❌

```
POST /payments {order_id, method, amount, bakong_transaction_id?}
  → validate order exists and not cancelled
  → sum existing payments + amount ≤ order total (else 422)
  → create payment with paid_at
  → if paid sum == order total → order_status = 'completed'
GET /orders/{id}/payments
```

For KHQR/Bakong: pending payment → gateway → webhook/verify → mark paid (idempotent by transaction ID). Needs a decision on whether gateway integration is in scope.

### 4.5 Planned discount flow ❌

```
Discount {name, type: percentage|fixed, value}
Apply to order → insert order_discounts row (order_id, discount_id)
Order total = subtotal − discounts (+ tax if added)
Remove discount → delete order_discounts row, recompute total
```

### 4.6 Planned inventory flow ❌

```
Ingredient {name, unit, stock_qty, reorder_level}
RecipeItem {product_id, ingredient_id, quantity}
On order confirm/prepare (inside DB transaction):
  for each order item → product → recipe items → decrease ingredient.stock_qty
  block or flag if stock_qty < required
On cancel/refund → restore quantities
Low stock: stock_qty ≤ reorder_level → alert/report
```

---

## 5. Build Sequence

### Step 0 — Decide before coding (see §6)
- Blade session auth approach, permission matrix, payment scope, stock policy, tax/service charge.

### Step 1 — Harden existing API ✅ done (50 tests / 240 assertions passing)
- [x] `/variants` behind `auth:api` + role middleware; duplicate middleware removed; JSON error envelope.
- [x] Order item mutations + total recalculation in DB transactions.
- [x] Feature tests for auth/categories/products/variants/orders/items/web auth.

### Step 2 — Finish remaining backend modules
- Customers, Tables, Roles, Ingredients, Recipe Items: full CRUD + routes + validation.
- Discounts + apply/remove on orders.
- Payments + order completion rule.
- Order status transition rules.
- Stock deduction on order lifecycle.

### Step 3 — Shared service layer + Blade session auth ⚠️ partial
- [ ] Extract `OrderService`, `InventoryService`, `PaymentService`.
- [x] Add `web` session login/logout, layout, navigation, flash messages.
- [x] Dashboard page (stats + recent orders).

### Step 4 — Blade pages
1. Login + dashboard
2. Categories / Products / Variants (with image upload)
3. Customers / Tables
4. POS order screen (needs light JS: Alpine.js or vanilla + fetch)
5. Orders list/detail + status board
6. Discounts / Payments
7. Ingredients / Recipes
8. Users / Roles
9. Reports

### Step 5 — Polish
- Responsive layout, validation states, empty states, pagination, permissions in UI.

---

## 6. Decisions to Confirm

| # | Question | Options | Suggested default |
|---|---|---|---|
| 1 | Blade auth | Session (`web` guard) vs JWT-in-cookie | Session guard, keep API on JWT |
| 2 | Shared controllers vs separate API/Web controllers | Separate `Web/` + `Api/` calling services | Separate with shared services |
| 3 | Permission matrix | Table in §4.1 | As listed |
| 4 | POS cart interactivity | Plain Blade + forms vs Alpine.js + fetch | Alpine.js (already have Vite/Tailwind) |
| 5 | Discounts calc | Order-level only vs per-item | Order-level first |
| 6 | Tax / service charge | Include now or later | Later, but design total formula |
| 7 | Payment scope | Record-only vs Bakong/KHQR gateway | Record-only first |
| 8 | Stock behavior | Block oversell vs allow + flag | Block with clear error, transaction-wrapped |
| 9 | Order creation | Server-side total only, empty order then add items | Yes, remove client total trust |
| 10 | Soft deletes / audit | Needed for orders/products? | Consider for orders/payments |
| 11 | Multi-branch | Now vs later | Later (Phase 3) |
| 12 | UI language/currency | English/Khmer, USD/KHR | Confirm |
| 13 | Reports needed | Daily sales, product mix, shifts | Daily sales + product mix first |

---

## 7. File Change Map (planned)

| Area | Existing | To add / change |
|---|---|---|
| Routes | `routes/api.php` | Fix variants auth; add routes for 8 stub modules; add Blade routes in `web.php` |
| Middleware | `CheckAdminRole`, `AdminMiddleware` | Consolidate; add role/permission middleware or policies |
| Controllers | 6 working, 8 empty | Implement 8 stubs; add `Web/` controllers |
| Services | none | `OrderService`, `InventoryService`, `PaymentService`, `DiscountService` |
| Models | 14 | Finish `OrderDiscount`, `Table`; extend `Order`, `ProductVariant` relations |
| Views | `welcome.blade.php` | `layouts/`, `auth/`, `dashboard`, CRUD pages, `pos/` |
| Tests | none (default examples) | Feature tests per module |
| Seeders | roles, admin | Sample categories/products/tables/customers (dev only) |

---

## 8. Risk Register

| Risk | Impact | Mitigation |
|---|---|---|
| Building UI before fixing permissions | UI exposes unsafe endpoints | Do Step 1 first |
| POS cart UX with plain Blade | Clunky, slow | Use Alpine.js + fetch, server as source of truth |
| Money rounding errors | Wrong totals/payments | Cent-based integer or consistent `decimal:2` casts + tests |
| Stock race conditions | Overselling | DB transactions + row locks on ingredient stock |
| Two auth layers diverging | Security holes | Shared services, single permission layer |
| No tests | Regressions during UI work | Add backend tests in Step 1 |
| Changing totals/discounts later | Rework on order model | Finalize total formula early (`subtotal − discount + tax`) |
