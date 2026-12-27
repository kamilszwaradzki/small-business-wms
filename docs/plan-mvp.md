# Small Business WMS: scope and domain

A small warehouse system for one company: products with photos, stock per warehouse,
stock movements, reservations, goods in transit from suppliers and QR labels.

## Scope

In:

- Products with photos (upload).
- Stock per warehouse, **calculated from movements**: receipt, issue, transfer, adjustment.
- Reservations: `available = on hand − reserved`.
- Goods in transit: purchase orders to suppliers with statuses; `in transit = ordered − received`.
- QR labels for products and warehouses.

Out (on purpose):

- Bin locations (rack/shelf), batches and FEFO, picking waves, scanner hardware integration.
- Multi-tenancy: one installation serves one company.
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
   A count or a downward adjustment records what is on the shelf even below what is reserved,
   and then releases the youngest reservations until the rest fits (ADR 0004).
5. **In transit comes from purchase orders**: the sum of `ordered − received` over orders in
   `Ordered` or `PartiallyReceived`. Receiving a line creates a receipt movement.
6. **Quantities are stored as integers in thousandths of the product's unit** (2.5 kg is 2500).
   Products counted in pieces or boxes accept whole numbers only. No floats anywhere.
7. `bin/console app:stock:reconcile` recomputes every `StockLevel` from the ledger and reports any drift.

### Photos

Allow-list of MIME types checked from the file content (JPEG, PNG, WebP), size limit 5 MB,
random file name, storage outside `public/`, served through a controller. Thumbnails with GD.

### QR labels

The QR code holds the URL of the product page (`/p/{sku}`) or the warehouse page. Scanning it with
a phone opens stock per warehouse with quick actions (issue, receipt). Labels print from an
HTML page with print CSS.

## Required tests

- Unit: every movement type, negative stock refused, reservation over `available` refused,
  PO status transitions (allowed and refused), partial receipt arithmetic.
- Integration: two concurrent issues of the last piece – exactly one succeeds.
- Functional: upload refuses a renamed `.php` file and an oversized image; a viewer cannot post a movement.
