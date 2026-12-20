# Small Business WMS

A warehouse management system for small businesses, in Symfony 7.4: products with photos, stock per warehouse
calculated from movements, reservations, goods in transit from suppliers, and QR labels.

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

## Decisions

- [ADR 0001: stock is calculated from movements](docs/adr/0001-stock-from-movements.md)
- [ADR 0002: integration with the TMS through a contract](docs/adr/0002-integration-with-tms.md)
- [ADR 0003: foreign keys across module tables](docs/adr/0003-foreign-keys-across-modules.md)
