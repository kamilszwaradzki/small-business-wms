# ADR 0002: Integration with the TMS through a contract

Status: accepted (2026-12-17)

## Context

The WMS should later work with the Freight Forwarding TMS: a transport order picks goods up from a
warehouse, and goods ordered from suppliers travel on transports the TMS tracks. The TMS is a
multi-tenant modular monolith (every row has `organization_id`). The WMS serves one company and
is single-tenant on purpose.

## Options

1. Merge the WMS modules into the TMS monolith. One deployment, but every WMS table needs
   `organization_id`, tenant filters and cross-tenant tests, and the two projects can no longer
   move at their own pace.
2. Keep two applications and integrate through a defined contract: an HTTP API and domain events.

## Decision

Option 2, built so that option 1 stays possible:

- **Same conventions as the TMS:** module layout `Domain/Model`, `Domain/Repository`,
  `Application`, `Infrastructure/Persistence/Doctrine/Mapping`, `UI`; XML mapping; typed UUID v7
  ids; shared value objects such as `Email` in `Shared/Domain/Model`.
- **Business logic lives in Application handlers.** Twig controllers, the API for the TMS and
  message consumers are thin adapters over the same handlers.
- **Links to other systems are explicit:** movements and reservations carry an
  `ExternalReference` (system + id, for example a TMS order id), not a free-text string.
- **Aggregates record domain events** (for example `StockReserved`, `StockIssued`,
  `PurchaseOrderLineReceived`). Publishing them to the TMS goes through an outbox and Messenger.
- **Identity stays separate.** People log in with a form. The TMS calls the WMS API with a machine
  token, never with a user's session.
- On the TMS side the WMS sits behind a port (`WarehouseProvider`), the same pattern as the
  freight exchange adapter.

## Consequences

- The WMS stays single-tenant; one WMS installation maps to one organization in the TMS.
- The API and event payloads are a contract: changing them needs versioning.
- Integration can be built and demoed with a mock on either side.
