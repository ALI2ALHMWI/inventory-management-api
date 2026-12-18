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

## Order Fulfillment Strategy

1. Each order must be fulfilled by exactly one warehouse.
2. The selected warehouse must have sufficient available stock for every order item.
3. Splitting an order across multiple warehouses is not supported.
4. All inventory reservations for an order must succeed atomically.
5. If no single warehouse can fulfill the entire order, order creation must fail.
6. The selected warehouse must be stored in the order record.

## Warehouse Selection Strategy

1. The system automatically selects the nearest eligible warehouse to the customer's shipping address.
2. A warehouse is eligible only if it can fulfill all order items in full.
3. Distance is initially calculated using geographic coordinates (Haversine formula).
4. Warehouse selection and inventory reservation must handle concurrent stock changes safely.
5. If reservation fails at the nearest warehouse, the system may attempt the next eligible warehouse.
6. The selected warehouse is stored in the order record.
7. An order must never be split across multiple warehouses.

### Required Location Data

- Warehouses must store latitude and longitude.
- Customer shipping addresses must support latitude and longitude.
- Location coordinates must be validated before distance calculations.

## Stock Transfer and Reconciliation

1. The system supports transfers between warehouses.
2. Each transfer has one source warehouse and one destination warehouse.
3. Stock is deducted from the source warehouse when the transfer is shipped.
4. Stock is added to the destination warehouse only when quantities are physically received.
5. A transfer supports multiple partial receipt operations.
6. Every receipt must be recorded separately, including its timestamp and receiving user.
7. The total received quantity must never exceed the shipped quantity.
8. Unreceived quantities remain in transit until received or reconciled.
9. Final shortages must be explicitly recorded during reconciliation.
10. A transfer can only be closed when all shipped quantities are accounted for through receipts or final shortages.
11. All stock changes must be recorded in inventory movements.
12. Shipping, receiving, and reconciliation operations must be transactional and protected against duplicate execution.


## Stock Condition Management

1. Inventory must distinguish between available, quarantined, and damaged stock.
2. Quarantined stock is physically present but unavailable for reservation or sale until inspected.
3. Damaged stock is physically present but unavailable for reservation or sale.
4. Received transfer quantities must be classified by their physical condition.
5. Quarantined stock may be reclassified as available or damaged after inspection.
6. Damaged stock write-offs must be recorded as inventory movements.
7. Stock availability must exclude reserved, quarantined, and damaged quantities.
8. All condition changes must preserve inventory consistency and maintain an auditable history.

## Company Scope

1. The system is designed for a single company.
2. Multiple warehouses are supported within the same company.
3. Users and roles belong to the same company environment.
4. Users may have access to one or multiple warehouses depending on their permissions.
5. Business data is not partitioned by company.
6. Multi-tenancy is outside the current project scope.