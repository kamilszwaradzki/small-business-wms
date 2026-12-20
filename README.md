# Small Business WMS

A warehouse management system for small businesses, in Symfony 7.4: products with photos, stock per warehouse
calculated from movements, reservations, goods in transit from suppliers, and QR labels.

Status: work in progress; login with roles, warehouses and products (list and search for everyone, create and edit for admins) and a stock levels table per product and warehouse are in place. Receipts, issues, transfers and adjustments work in the application layer, with row locks so concurrent issues cannot take more than is on hand. Scope and domain rules are in [docs/plan-mvp.md](docs/plan-mvp.md).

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

## Decisions

- [ADR 0001: stock is calculated from movements](docs/adr/0001-stock-from-movements.md)
