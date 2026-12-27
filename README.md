# Small Business WMS

A warehouse management system for small businesses, in Symfony 7.4: stock per warehouse calculated
from movements, with stocktakes, adjustments and reservations that hold up under concurrent requests.

I built it after working on warehouse systems for seafood wholesalers at a previous job. Several rules here come from problems I saw there: goods weighed in kilograms next to goods counted in pieces, stocktakes that set stock to what is on the shelf, and concurrent orders that must not take more than is in stock.

## What works

- Login with two roles, `warehouse` and `admin`, and a limit on failed attempts.
- Warehouses: list for everyone; create, edit and delete for admins (deleting is refused once a warehouse has stock movements).
- Products: list and search for everyone; create and edit for admins. A product is measured in kilograms or litres, or counted in pieces or boxes; counted ones accept whole numbers only.
- Receipts, issues and transfers between warehouses through forms, with an optional document number.
- Adjustments with a required reason, and stocktakes that set stock to the counted quantity; both admin only.
- Stock levels per product and warehouse, on hand, reserved and available, and a product page with its stock everywhere and its movement history, 50 movements per page, each with its author.
- Reservations for an order: a list of active ones, reserving through a form, releasing, and fulfilling with an issue. Reserved stock is kept out of reach of other issues, and a refused issue says how much is available and how much is reserved.
- Stock found missing by a count or an adjustment releases the youngest reservations that no longer fit ([ADR 0004](docs/adr/0004-stock-found-missing-releases-reservations.md)).
- Row locks in a fixed order, checked by tests with parallel worker processes (below).

## Planned

- Publishing domain events through an outbox to the TMS.
- Goods in transit from supplier purchase orders.
- Product photos and QR labels.

Scope and domain rules are in [docs/plan-mvp.md](docs/plan-mvp.md).

## Screenshots

Stock per warehouse, with what is reserved for orders and what is still available:

![Stock levels](docs/screenshots/stock.png)

A product's stock in every warehouse and its movement history, including a stocktake that wrote off weight lost after thawing:

![Product page](docs/screenshots/product.png)

Active reservations, each fulfilled with an issue or released:

![Reservations](docs/screenshots/reservations.png)

An issue refused because the rest of the stock is reserved:

![Refused issue](docs/screenshots/issue-error.png)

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

## Domain events

Aggregates record domain events such as `StockIssued`, `StockReserved` and `ReservationReleased`, the
contract for the TMS integration in ADR 0002. Nothing publishes them yet: they are ready for an outbox
that will send them on, and are covered by unit tests only.

## Decisions

- [ADR 0001: stock is calculated from movements](docs/adr/0001-stock-from-movements.md)
- [ADR 0002: integration with the TMS through a contract](docs/adr/0002-integration-with-tms.md)
- [ADR 0003: foreign keys across module tables](docs/adr/0003-foreign-keys-across-modules.md)
- [ADR 0004: stock found missing releases reservations](docs/adr/0004-stock-found-missing-releases-reservations.md)
