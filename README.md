# Flash-Sale Checkout (Laravel 12)

Compact API that sells a single seeded product with finite stock using MySQL/InnoDB (or any DB in dev), prevents overselling under concurrency, supports short‑lived holds (~2 minutes) that reduce available stock immediately and auto‑release, creates orders from single‑use holds, and provides an idempotent, out‑of‑order‑safe payment webhook.

## Overview

- **Stock accounting**: `products.available_stock` is the source of truth. Holds atomically decrement it; expiries/cancellations increment it. Orders do not change stock.
- **Holds**: Status `active|used|expired|cancelled`. TTL from `config/hold.php` (`HOLD_TTL_SECONDS`, default 120s). Expiry runs via `holds:expire` and scheduler, safe for double‑run.
- **Idempotency**: Client supplies `X-Idempotency-Key` for holds, orders, and webhook events. DB unique indices enforce dedupe. Services are written to be idempotent.
- **Out‑of‑order webhook**: Events stored in `payment_events`. If an order isn’t present yet, events are kept and applied after order creation by `OrderService::createFromHold()`.
- **Caching (fast reads, never stale stock)**: Static product fields are cached. Live `available_stock` is always read from DB and cache invalidated after mutations to avoid stale stock.
- **Deadlock/race handling**: Critical paths use a retry helper around transactions and row‑level updates to survive transient deadlocks/timeouts.

## Data model

- `products(id, name, price_cents, total_stock, available_stock)`
- `holds(id, uuid, product_id, quantity, status, expires_at, idempotency_key, order_id)`
- `orders(id, uuid, product_id, hold_id, quantity, amount_cents, status, order_key)`
- `payment_events(id, event_key, order_uuid, order_id, status, payload, applied_at)`

Key indices: unique on `holds.idempotency_key`, `orders.hold_id`, `orders.order_key`, `payment_events.event_key`.

## API

- `GET /api/products` — list product(s) with live `available_stock`
- `GET /api/products/{id}` — product by id with live `available_stock`
- `POST /api/holds` — create hold; headers: `X-Idempotency-Key`
  - body: `{ product_id:int, quantity:int }`
- `POST /api/orders` — create order from hold; headers: `X-Idempotency-Key`
  - body: `{ hold_uuid:uuid, order_uuid?:uuid }`
- `POST /api/payments/webhook` — idempotent webhook; headers: `X-Idempotency-Key`
  - body: `{ order_uuid:uuid, status:"succeeded|failed", payload?:object }`

## Invariants

- Total successful hold decrements never exceed initial stock; each release path (expiry/cancel/failure) restores stock exactly once.
- A hold can be used at most once to create an order. Orders transition only from `pending_payment` → `paid|cancelled`.
- Webhook retries or early arrival cannot corrupt final order state; events are deduped and applied once.
- Product reads never return stale stock values.

## Run locally

1) Install deps
```
composer install
cp .env.example .env
php artisan key:generate
```

2) Choose DB
- For quick start: sqlite (already provisioned). Then:
```
php artisan migrate --seed
```
- For MySQL/InnoDB (recommended for concurrency test): set in `.env`:
```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=flash_sale
DB_USERNAME=root
DB_PASSWORD=secret
```
Then run `php artisan migrate --seed`.

3) Start API and scheduler
```
php artisan serve
php artisan schedule:work
```

## Tests

Run all tests (sqlite default):
```
php artisan test
```

- **Concurrency boundary (no oversell)**: `tests/Feature/HoldConcurrencyTest.php` spawns parallel CLI holds. It is skipped unless `DB_CONNECTION=mysql` (InnoDB).
- **Hold expiry restores availability**: `tests/Feature/HoldExpiryTest.php`.
- **Webhook idempotency**: `tests/Feature/WebhookIdempotencyTest.php` proves repeated event keys don’t double‑apply.
- **Webhook‑before‑order**: `tests/Feature/WebhookEarlyArrivalTest.php` shows out‑of‑order safety.

## Ops: logs & metrics

- Logs: `storage/logs/laravel.log`.
- Structured events: `hold.create.*`, `hold.expired`, `hold.cancel.*`, `db.retry`, `webhook.dedupe`, `payment.*`.
- Scheduler: `holds:expire` runs every minute with `withoutOverlapping()->onOneServer()` to avoid double‑run.

## Notes

- No heavy third‑party concurrency/idempotency libs; correctness is implemented with transactions, conditional updates, and unique keys.
- For realistic concurrency verification, use MySQL/InnoDB and run the concurrency test.
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
