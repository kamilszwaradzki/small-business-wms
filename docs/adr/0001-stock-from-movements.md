# ADR 0001: Stock is calculated from movements

Status: accepted (2026-12-16)

## Context

A warehouse system can store the stock level as a number that screens edit, or derive it
from a ledger of movements. Editing a number loses the history and hides mistakes.

## Decision

Every change of stock is a `StockMovement` (receipt, issue, transfer, adjustment). Movements are
append-only. `StockLevel` is a projection, updated in the same database transaction as the movement,
with a row lock so that concurrent issues cannot take stock below zero. A reconcile command
recomputes the projection from the ledger.

## Consequences

- Full history per product and warehouse, and "who changed what" for free.
- A wrong movement is corrected with an adjustment, never deleted.
- Reads stay cheap (one row per product and warehouse); the projection must be kept in step,
  which the reconcile command and an integration test check.
