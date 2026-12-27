# ADR 0004: Stock found missing releases reservations

Status: accepted (2026-12-27)

## Context

Reserved stock is protected: an issue, a transfer or an adjustment may take only what is
available, `on hand − reserved`. A stocktake broke that rule in practice. With 10 on hand,
8 of them reserved, and 5 found on the shelf, the count had to take 5, but only 2 were
available, so the count was refused. The database would refuse it too, because it checks
`reserved <= on hand`. The goods were gone anyway, so the system refused to record what was
true. A downward adjustment for damaged goods has the same problem.

Three options were considered:

1. Let the count through and release the reservations that no longer fit.
2. Let the count through, keep the reservations and mark them as short until someone resolves
   them. This needs the database check loosened and a new reservation state.
3. Refuse the count until someone releases reservations by hand.

## Decision

Option 1. A count or a downward adjustment always records what is on the shelf:

- They write stock off without the availability check (`StockLevel::writeOff`). Taking more
  than is on hand is still refused.
- If more is then reserved than is on hand, whole reservations are released, youngest first,
  until the rest fits. The oldest orders keep their goods. A reservation is never shrunk,
  because its quantity is what the order asked for.
- Everything happens in the same transaction, so `reserved <= on hand` holds at commit and
  the database check stays as it is.
- Each released reservation records `ReservationReleased`, so the order's owner can be told.

Every handler that touches reservations now locks the stock level first and the reservation
second, then reads the reservation's current state. Releasing and fulfilling used to lock the
reservation first, which together with a count would have locked the two rows in opposite
orders and could deadlock.

## Consequences

- A stocktake can always be saved, and the stock matches the shelf.
- An order can lose its reservation without anyone touching it. Until events reach the TMS,
  the reservation list is the only place that shows it.
- Releasing whole reservations can free more than the shortfall: with reservations of 4 and 4,
  and 5 found, the second is released and 1 unit becomes available again.
