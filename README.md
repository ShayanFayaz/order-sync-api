# order-sync-api

A small REST service that hands out **globally-sequential order numbers across multiple sites** — safely, with no duplicates, even when requests arrive at the same time or get retried.

This is a clean, standalone version of a system I built and ran in production for a multi-site B2B business, where several storefronts had to share one continuous order-number sequence for accounting.

## The problem

Multiple sites, one shared order-number series. Two things make this harder than a plain auto-increment:

1. **Concurrency** — two orders placed at the same instant must never get the same number.
2. **Retries** — if the network drops and the client retries, it must not burn a second number for the same order.

## The approach

- **Row-level locking** (`SELECT ... FOR UPDATE`) around the shared counter, inside a transaction, so concurrent callers are serialized at exactly the point that matters.
- **Idempotency keys** — each order attempt carries a unique key. Replaying the same key returns the *same* number instead of allocating a new one, which makes retries safe.
- **An audit trail** — every allocation records the site and timestamp, so any number can be traced back.

## API

```
POST /allocate
{ "site": "ca-main", "idempotency_key": "order-abc-123" }

200 OK
{ "order_number": 1041, "site": "ca-main", "replayed": false }
```

Send the same `idempotency_key` again and you get the same `order_number` back with `"replayed": true`.

## Run it locally

```bash
# 1. Create the schema
mysql -u root order_sync < schema.sql

# 2. Start the API
composer serve        # or: php -S localhost:8080 -t public

# 3. Call it
curl -X POST localhost:8080/allocate \
  -H 'Content-Type: application/json' \
  -d '{"site":"ca-main","idempotency_key":"order-abc-123"}'
```

## Tests

```bash
composer install
composer test
```

The test suite runs against in-memory SQLite (no setup) and covers sequential allocation, idempotent replay, and input validation.

## Stack

PHP 8 (OOP, PDO) · MySQL / MariaDB · REST/JSON · PHPUnit

## License

MIT
