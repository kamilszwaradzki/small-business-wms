# Small Business WMS

A warehouse management system for small businesses, in Symfony 7.4: products with photos, stock per warehouse
calculated from movements, reservations, goods in transit from suppliers, and QR labels.

Status: work in progress; login with roles is in place. The plan is in [docs/plan-mvp.md](docs/plan-mvp.md).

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

The password is asked twice and never passed as an argument. Roles: `warehouse` (default) and `admin`,
which includes everything `warehouse` can do.

## Security

- Form login with CSRF on login and logout; every page except `/login` and `/health` needs a logged-in user.
- Passwords are hashed with Symfony's `auto` hasher and must have at least 12 characters.
- A wrong password and an unknown email get the same error message.

## Decisions

- [ADR 0001: stock is calculated from movements](docs/adr/0001-stock-from-movements.md)
- [ADR 0002: integration with the TMS through a contract](docs/adr/0002-integration-with-tms.md)
