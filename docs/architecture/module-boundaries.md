# Module Boundaries

## Products Module

Owns product information, SKUs, categories, and product-related business rules.

## Warehouses Module

Owns warehouse information and warehouse-related business rules.

## Inventory Module

Owns:

- Stock records for each product and warehouse.
- Physical stock quantities (`on_hand`).
- Reserved stock quantities (`reserved`).
- Stock reservations associated with orders.
- Inventory movements and stock history.
- Stock availability calculations.

### Stock Management Rules

1. A product may exist in multiple warehouses.
2. Each product-warehouse combination must have one unique stock record.
3. Stock availability is calculated as:

   `available = on_hand - reserved`

4. Creating a reservation increases `reserved` without decreasing `on_hand`.
5. Releasing a reservation decreases `reserved` without changing `on_hand`.
6. Fulfilling a reservation decreases both `on_hand` and `reserved`.
7. Inventory operations must preserve data consistency through database transactions and appropriate concurrency control.
8. Every physical stock change must be recorded as an inventory movement.

## Orders Module

Owns order records, order items, and the order lifecycle.

Orders interact with Inventory through explicitly defined operations to reserve, release, and fulfill stock.

## Payments Module

Owns payment records, payment statuses, gateway integration, and payment-related business rules.

## Module Communication

Modules communicate through explicit interfaces, direct method calls for critical synchronous operations, and events for decoupled reactions where appropriate.

## Reservation Expiration

1. Every reservation must have an expiration timestamp (`expires_at`).
2. Reservation expiration duration must be configurable.
3. Expired reservations must automatically release their reserved quantities.
4. Expiration processing must be safe against concurrent payment, cancellation, and fulfillment operations.
5. A reservation must never be released or fulfilled more than once.
6. Payment success received after reservation expiration must follow an explicit recovery or refund policy.
7. Expiration processing will use Laravel Scheduler and transactional processing.
8. The default reservation expiration duration is 20 minutes.
9. The expiration duration must be configurable through Laravel configuration.
10. Reservation validity must be checked during critical operations, not only by the scheduled expiration process.