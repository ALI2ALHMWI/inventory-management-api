# Module Boundaries

This document defines V1 module ownership and the main collaboration rules. It is an architectural guide; implementation details may be refined as migrations and use cases are built.

## Authentication Module

Owns registration, login, email verification, password reset/change, and API token lifecycle. Authentication identifies the user; account status and authorization are separate concerns.

## Users & Access Control Module

Owns customer and employee profiles, roles, permissions, employee invitations, customer addresses, account status, and account-deletion requests.

Customers may self-register. Employees are created or invited by an authorized manager; public employee registration is not supported.

### User and Profile Data Model

- The `users` table stores authentication identity and account-level state, including `status` and soft-deletion timestamp.
- The optional `user_profiles` record is a one-to-one extension of a user, keyed by `user_id` as both its primary key and foreign key.
- Profile fields in V1 are `phone` (nullable, not used for login or SMS verification) and `avatar_path` (nullable; stores a Laravel Storage path, not the image binary).
- A user may exist without a profile row; the profile is created when profile data is first stored.
- Soft-deleting a user does not delete the related profile row. A physical user deletion cascades to the profile through the foreign key.
- Profile updates must not change historical order contact or shipping snapshots.

### Customer Address Data Model

- The `customer_addresses` table belongs to the Users module and references `users.id` through `user_id`.
- A customer may own multiple saved addresses; employees do not use this table for shipping addresses.
- Address fields include recipient/contact details, a two-character ISO 3166-1 alpha-2 country code, city/street details, optional region/building/apartment/postal code, and optional decimal latitude/longitude coordinates.
- `is_default` marks the customer's default address. The database enforces at most one default address per user with a stored generated `default_user_id` column and a unique index. Non-default rows produce NULL in that generated column, allowing multiple non-default addresses.
- The generated column is MySQL-specific. Application operations that create addresses or change the default must additionally use transactions and lock the owning user row to serialize concurrent changes.
- Address creation uses the authenticated user's relationship to assign ownership; client-provided `user_id` is ignored. Only an explicit allowlist of address fields is accepted.
- Address updates accept address-detail fields only; they cannot change `user_id` or `is_default`. Changing the default is handled by a dedicated operation.
- Default-address switching and address deletion retrieve the target through the owning user's `addresses()` relationship to verify ownership.
- The first address becomes default automatically. Creating a new address with the default flag replaces the previous default. Updating address details preserves the current default status.
- Deleting a default address promotes the oldest remaining address, ordered by `created_at` and then `id`. Deleting the final address leaves the user without a default.
- Deleting a user physically cascades to their saved addresses; soft deletion does not physically remove them.
- Saved-address edits/deletions must never mutate historical order shipping/contact snapshots.
- Checkout selects the default address initially, but the customer may choose another saved address or provide a new destination. Guest checkout does not create a saved address record.

## Catalog Module

Owns category hierarchy, product identity and catalog attributes, product pricing/cost, product images, and customer-facing catalog visibility rules.

### Category Data Model and Rules

- The `categories` table stores `parent_id` (nullable self-reference), `name`, globally unique `slug`, `is_active`, timestamps, and soft-delete timestamp.
- Category hierarchy has no fixed depth limit. Category names are not unique.
- Category slugs are generated from the name on creation, may be manually edited, and do not automatically change when the name changes. Slugs remain unique across soft-deleted categories.
- Categories can be active or inactive independently; deactivating a parent does not automatically deactivate descendants.
- A category may only be created or moved under an active, non-deleted parent. Self-parenting and cycles are prohibited.
- Soft deletion and force deletion are blocked while any product or child category is associated, including soft-deleted records. Foreign keys use restrictive deletion.
- Restore is allowed only if the parent, when present, exists and is active and non-deleted. Restoring a parent does not restore children automatically.
- A product is customer-visible only if it and its complete category ancestor chain are active and non-deleted.

### Product Data Model and Rules

- The `products` table belongs to one category and stores `name`, globally unique `slug`, unique `sku`, nullable unique `barcode`, optional text `brand`, optional `description`, `price` DECIMAL(12,2), nullable `cost` DECIMAL(12,2), `status`, `is_featured`, optional SEO fields, timestamps, and soft-delete timestamp.
- Product variants and tags are out of scope for V1. Products are sold by the piece and quantities are whole numbers.
- Product status is limited to `draft`, `active`, and `inactive`, represented in PHP by a backed enum. Draft/inactive products may have zero price; active products require a price greater than zero. Price and cost cannot be negative.
- Slugs are generated from product names on creation and may be manually edited; renaming does not regenerate them. Slugs, SKUs, and non-null barcodes remain unique across soft-deleted products. A changed SKU/barcode is released for reuse; no identifier-history table is used.
- Brand is plain optional text; no separate brands table is included in V1. Price is USD only. Catalog does not own stock or availability; those belong to Inventory.
- Catalog search fields are name, SKU, barcode, and brand. Filters include category, status, and featured state. Sort columns/directions must be allowlisted and results paginated.

### Product Image Data Model and Rules

- The `product_images` table belongs to a product and stores a Storage `path`, optional `alt_text`, `sort_order`, and `is_primary`.
- A product may have zero or more images. When it has one or more images, exactly one must be primary.
- A stored generated nullable `primary_product_id` with a unique index enforces at most one primary image per product. Application operations maintain the exactly-one rule when images exist.
- On primary image deletion, the remaining image with the lowest `sort_order` (then lowest `id`) is promoted. Reordering and primary changes are transactional.
- Soft-deleting a product preserves its image records/files. Force deletion removes image records and files after the database transaction commits; robust cleanup may use a queued job/outbox.
- Force deletion must not bypass downstream Inventory or Orders references and erase required history.

## Warehouses Module

Owns warehouse records, warehouse location data, and employee assignments to warehouses.

## Inventory Module

Owns:
- Per-product, per-warehouse stock balances.
- Reservations and reservation state.
- Inventory movements and stock history.
- Stock condition classification.
- Inter-warehouse transfers and reconciliation.

### Stock Model

The inventory balance distinguishes:
- `on_hand`: total physical quantity in the warehouse.
- `reserved`: quantity reserved for orders; this is a subset of saleable physical stock.
- `quarantined`: physical quantity unavailable pending inspection.
- `damaged`: physical quantity unavailable because it is damaged.

The availability formula is:

`available = on_hand - reserved - quarantined - damaged`

The quantities must be modeled so that categories do not overlap or get double-counted. Every product/warehouse pair has one unique stock record.

### Stock Operations

1. Reserving stock increases `reserved`; it does not reduce `on_hand`.
2. Releasing a reservation decreases `reserved`; it does not change `on_hand`.
3. Shipping reserved goods decreases both `on_hand` and `reserved`.
4. Quarantined and damaged quantities cannot be reserved.
5. Every physical stock change is recorded as an immutable inventory movement.
6. Corrections are represented by new movements, not by editing historical movements.
7. Stock-changing operations use transactions and appropriate concurrency control.

## Orders Module

Owns checkout, order records/items, order status, warehouse allocation reference, shipment records/items, and cancellation records.

Orders coordinates with Inventory for warehouse selection, reservation, release, and shipment stock changes. An order is assigned to exactly one warehouse in V1. Partial shipments are supported.

Guest orders have no account foreign key and retain immutable customer/contact/shipping snapshots. Registered orders may reference a user but also retain snapshots so later profile/address edits do not change order history.

## Payments Module

Owns payment attempts, gateway integration, webhook processing, payment state, COD collection records, and refund records.

Order and payment lifecycles are separate. Payment operations must be idempotent and auditable. Refunds are executed by Payments when requested through an authorized workflow such as Returns or eligible cancellation.

## Returns Module

Owns all return requests and return processing. Returns require manual approval by an authorized employee. The module coordinates inspected item disposition with Inventory and approved refunds with Payments. Order cancellation is not a substitute for a return.

## Notifications Module

Owns notification delivery and templates. Notifications are non-critical side effects and should be dispatched after the originating transaction commits.

## Reports Module

Owns reporting and analytical queries. It may read data across modules through documented query boundaries, but must not become an alternative write path for operational data.

## Module Communication

Use explicit application services for synchronous operations requiring a result or atomicity. Use events/listeners and queued jobs for decoupled reactions and non-critical work. Cross-module transactions are allowed when required for business consistency, while each module retains ownership of its rules.

## Reservation Expiration

1. The default reservation duration is 20 minutes and is configurable.
2. This expiry applies only to online-payment orders that are still awaiting payment confirmation.
3. Cash on Delivery reservations do not expire through this 20-minute payment timeout.
4. Once online payment is confirmed, the reservation remains active until shipment or cancellation.
5. Expiration processing cancels an unpaid online order and releases its reservations atomically.
6. Payment confirmation, expiration, cancellation, and fulfillment must be safe against concurrent execution.
7. A reservation must never be released or fulfilled more than once.
8. A late payment confirmation after expiry must follow an explicit recovery/refund policy; it must not silently recreate stock reservations.
9. Laravel Scheduler may trigger expiry processing, but critical validity checks belong in transactional application operations as well.

## Order Fulfillment Strategy

1. Each order is fulfilled by exactly one warehouse in V1.
2. The selected warehouse must have sufficient available stock for every order item.
3. Splitting one order across multiple warehouses is not supported.
4. All reservations for an order must succeed atomically.
5. If no single eligible warehouse can fulfill the entire order, checkout fails without partial reservations.
6. The selected warehouse is stored on the order.

## Warehouse Selection Strategy

1. Automatically select the nearest eligible warehouse to the shipping address.
2. A warehouse is eligible only if it can fulfill every item in full.
3. Initially calculate distance from validated latitude/longitude coordinates using the Haversine formula.
4. If reservation fails at the nearest candidate because stock changed concurrently, the system may try the next eligible warehouse.
5. Persist the selected warehouse on the order.
6. Customer shipping addresses and warehouses need coordinates for distance-based selection; address geocoding and coordinate acquisition are implementation concerns.

## Stock Transfers

1. Each transfer has one source and one different destination warehouse.
2. Reserved stock cannot be transferred.
3. Source stock is deducted when the transfer is shipped.
4. Destination stock is added only when goods are physically received.
5. Partial receipts are supported and each receipt records its timestamp and receiving user.
6. Total received quantity cannot exceed shipped quantity.
7. Unreceived goods remain in transit and unavailable at both warehouses.
8. A transfer closes only when shipped quantities are accounted for by receipts or explicit shortage reconciliation.
9. Each receipt quantity is classified as available, quarantined, or damaged.
10. Shipping, receiving, and reconciliation are transactional, idempotent, and recorded in inventory movements.

## Stock Condition Management

1. Quarantined stock is physically present but unavailable pending inspection.
2. Damaged stock is physically present but unavailable for sale/reservation.
3. Inspection may reclassify quarantined stock as available or damaged.
4. Damaged write-offs create inventory movements.
5. Condition changes must preserve quantity invariants and maintain an auditable history.

## Company and Warehouse Access Scope

1. The system serves one company; there is no `company_id` or tenant partition in V1.
2. Multiple warehouses operate within that company.
3. Employees may be assigned to one or more warehouses.
4. Warehouse-scoped permissions apply only to assigned warehouses; administrators have global warehouse access.
5. An employee's permissions are consistent across their assigned warehouses in V1; per-warehouse permission overrides are not supported.
