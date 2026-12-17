# Small Business WMS

A warehouse management system for small businesses, in Symfony 7.4: products with photos, stock per warehouse
calculated from movements, reservations, goods in transit from suppliers, and QR labels.

Status: skeleton. The plan and stages are in [docs/plan-mvp.md](docs/plan-mvp.md).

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

## Decisions

- [ADR 0001: stock is calculated from movements](docs/adr/0001-stock-from-movements.md)
- [ADR 0002: integration with the TMS through a contract](docs/adr/0002-integration-with-tms.md)
