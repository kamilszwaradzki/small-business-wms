# Small Business WMS: MVP plan

A small warehouse system for one company: products with photos, stock per warehouse,
stock movements, reservations, goods in transit from suppliers and QR labels.
The goal is a working demo in 60–100 hours, built alongside FreightFlow.

## Scope

In:

- Products with photos (upload).
- Stock per warehouse, **calculated from movements**: receipt, issue, transfer, adjustment.
- Reservations: `available = on hand − reserved`.
- Goods in transit: purchase orders to suppliers with statuses; `in transit = ordered − received`.
- QR labels for products and warehouses.

Out (on purpose):

- Bin locations (rack/shelf), batches and FEFO, picking waves, scanner hardware integration.
- Multi-tenancy (FreightFlow already shows tenant isolation).
- Pricing, invoicing, valuation of stock.

## Modules

Each module has `Domain / Application / Infrastructure / UI`. Deptrac checks the layer rules.

| Module | Holds |
| --- | --- |
| `Catalog` | `Product` (SKU, name, unit, description), `ProductPhoto` |
| `Inventory` | `Warehouse`, `StockMovement` (append-only ledger), `StockLevel` (projection), `Reservation` |
| `Purchasing` | `Supplier`, `PurchaseOrder` + `PurchaseOrderLine` |
| `Labels` | QR code generation and the print page |
| `Identity` | Users and login (form login, roles `ROLE_WAREHOUSE`, `ROLE_ADMIN`) |
| `Shared` | Ids, clock, health check, layout |

## Domain model

```
Product ──< ProductPhoto
   │
   ├──< StockMovement >── Warehouse        (type, qty > 0, from?, to?, reference, occurredAt, createdBy)
   ├──< StockLevel    >── Warehouse        (onHand, reserved) – projection of movements + reservations
   ├──< Reservation   >── Warehouse        (qty, reference, status: Active | Released | Fulfilled)
   └──< PurchaseOrderLine >── PurchaseOrder >── Supplier
                                   (status: Draft → Ordered → PartiallyReceived → Received | Cancelled)
```

### Rules

1. **Movements are the source of truth.** A movement is never edited or deleted; a mistake is fixed
   with an adjustment. `StockLevel` is updated in the same transaction as the movement.
2. **Stock never goes negative.** An issue or a transfer locks the `StockLevel` row
   (`SELECT … FOR UPDATE`) and checks `available` before it writes.
3. **A transfer is one movement** with both `from` and `to` warehouse, so it can never be half done.
4. **Reservations reduce `available`, not `on hand`.** Fulfilling a reservation creates an issue
   movement and closes the reservation in one transaction.
5. **In transit comes from purchase orders**: the sum of `ordered − received` over orders in
   `Ordered` or `PartiallyReceived`. Receiving a line creates a receipt movement.
6. **Quantities are integers** in the product's unit (pieces). No floats anywhere.
7. `bin/console app:stock:reconcile` recomputes every `StockLevel` from the ledger and reports any drift.

### Photos

Allow-list of MIME types checked from the file content (JPEG, PNG, WebP), size limit 5 MB,
random file name, storage outside `public/`, served through a controller. Thumbnails with GD.

### QR labels

The QR code holds the URL of the product page (`/p/{sku}`) or the warehouse page. Scanning it with
a phone opens stock per warehouse with quick actions (issue, receipt). Labels print from an
HTML page with print CSS.

## Stages

| Stage | Content | Estimate |
| --- | --- | --- |
| W1 | Skeleton (done), login, Twig layout, warehouses and products (CRUD without photos) | 8–12 h |
| W2 | Movements + stock levels: receipt, issue, transfer, adjustment; no negative stock; concurrency test; movement history | 10–15 h |
| W3 | Reservations: reserve, release, fulfil; on hand / reserved / available view | 8–12 h |
| W4 | Suppliers and purchase orders, partial receipts, in transit column | 10–15 h |
| W5 | Product photos (secure upload) and QR labels with print page | 8–12 h |
| W6 | Demo data and scenario, low-stock dashboard, README with screenshots, reconcile command | 8–12 h |

Each stage ends green in CI with tests for its rules, the failing paths included.

## Tests to have by the end

- Unit: every movement type, negative stock refused, reservation over `available` refused,
  PO status transitions (allowed and refused), partial receipt arithmetic.
- Integration: two concurrent issues of the last piece – exactly one succeeds.
- Functional: upload refuses a renamed `.php` file and an oversized image; a viewer cannot post a movement.
