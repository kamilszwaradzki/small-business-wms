# Small Business WMS

A warehouse management system for small businesses, in Symfony 7.4: products with photos, stock per warehouse
calculated from movements, reservations, goods in transit from suppliers, and QR labels.

I built it after working on warehouse systems for seafood wholesalers at a previous job. Several rules here come from problems I saw there: goods weighed in kilograms next to goods counted in pieces, stocktakes that set stock to what is on the shelf, and concurrent orders that must not take more than is in stock.

Status: work in progress; login with roles, warehouses and products (list and search for everyone, create and edit for admins, who can also delete a warehouse that has no stock movements) and a stock levels table per product and warehouse are in place, with a page per product showing its stock in every warehouse and its movement history, 50 movements per page. Receipts, issues and transfers can be entered through forms by every user, with an optional document number; admins can also adjust stock with a required reason, or enter a counted quantity and have the difference recorded as an adjustment. Each movement records who made it, and the history shows that user's email, or "nieznany" once the account is gone; row locks keep concurrent issues from taking more than is on hand, and transfers lock both warehouses in a fixed order so opposite transfers cannot deadlock, which tests with parallel worker processes check. Scope and domain rules are in [docs/plan-mvp.md](docs/plan-mvp.md).

## Stack

PHP 8.4, Symfony 7.4, Doctrine ORM (XML mapping), PostgreSQL 17, Twig.
QA: PHPStan level 8, PHP CS Fixer, Deptrac, PHPUnit; GitHub Actions.

## Run

```bash
make up        # builds and starts nginx, php, postgres
make install   # composer install inside the container
make migrate
make qa        # coding standard, PHPStan, Deptrac, tests
```

The app runs on http://localhost:8081 (`/health` checks the database).

Create the first user, then log in at `/login`:

```bash
docker compose exec php bin/console app:user:create admin@example.com --role=admin
```

Roles: `warehouse` (default) and `admin`. Login is limited to 5 failed attempts per minute for each email and IP.

## Concurrency tests

Four integration tests run real worker processes against PostgreSQL at the same moment, each with its own connection:

- 8 workers issue the last unit of a product: exactly one succeeds and the stock ends at zero.
- 4 workers move stock A→B while 4 move it B→A: all succeed, nothing deadlocks and the total stays the same.
- 8 workers each reserve 2 of 10 units: exactly 5 succeed and the reserved stock ends at 10.
- 4 workers fulfil one reservation while 4 release it: exactly one succeeds, and stock and movements match whichever won.

All four were checked to fail when the safeguard is removed. Without the row lock, 2, 6 and 8 of the 8 issues went through in three runs, each overwriting the others' update. With both levels always locked source first, PostgreSQL reported a deadlock in every run. Without the row lock, the reservation test failed in both runs. Without the lock on the reservation, a second worker closed it again and ran into reserved stock that was already gone.

## Decisions

- [ADR 0001: stock is calculated from movements](docs/adr/0001-stock-from-movements.md)
- [ADR 0002: integration with the TMS through a contract](docs/adr/0002-integration-with-tms.md)
- [ADR 0003: foreign keys across module tables](docs/adr/0003-foreign-keys-across-modules.md)
- [ADR 0004: stock found missing releases reservations](docs/adr/0004-stock-found-missing-releases-reservations.md)
