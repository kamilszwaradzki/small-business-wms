# ADR 0003: Foreign keys across module tables

Status: accepted (2026-12-20)

## Context

Modules refer to each other by id only: a stock movement holds a `ProductId`, not a `Product`,
and Deptrac keeps Inventory from importing Catalog. The Doctrine mapping therefore has no
associations, and the database had no foreign keys. Handlers check that the product and
warehouse exist, but nothing stops a movement written past them (a script, a future import,
manual SQL), and a warehouse could be deleted while a movement for it was being saved.

## Decision

All modules share one PostgreSQL database, so the database guards integrity across their tables:

- Stock movements and stock levels get foreign keys to `inventory_warehouses` and `catalog_products`,
  with `ON DELETE RESTRICT`.
- `created_by` gets no foreign key. Movements are an audit trail and must outlive a deleted or
  anonymised user; an unknown author is shown as such.
- The keys live in a `postGenerateSchema` listener in Inventory's infrastructure, which names
  the tables but imports nothing from Catalog. Migrations are generated from it and schema
  validation sees the keys.

## Consequences

- A movement of an unknown product or warehouse fails in the database, whatever code wrote it.
- Deleting a warehouse that has movements fails even if it races a new movement, because the
  insert locks the referenced row.
- Code-level module boundaries stay as they are. Moving a module to its own database means
  dropping its foreign keys in one migration.
- DBAL adds an index for every foreign key whose columns no index covers exactly, so `product_id`
  has a single-column index beside the composite ones.
