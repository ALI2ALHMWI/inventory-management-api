# V1 Business Rules

This document records the agreed business behavior for the first version. Detailed validation, schema constraints, and state transitions will be implemented and tested with each module.

## Accounts and Authentication

- Customers may self-register. Employees are created or invited by an authorized manager; there is no public employee registration.
- Login uses email and password through one authentication endpoint. The server determines the account type and permissions.
- Multiple Sanctum tokens/devices may remain active. Logging out may revoke the current token or all tokens.
- Customer email verification is required before placing account-based orders, but not for registration, login, browsing, or cart activity. Guest checkout is exempt.
- Employees must verify their email before accessing internal features.
- Account status is separate from email verification: `active`, `inactive`, or `suspended`. Inactive and suspended users cannot use the API; status changes are audited and all existing tokens are revoked when access is disabled.
- Customers can have optional editable phone numbers. Phone numbers are not used for login or SMS verification.
- Customer profiles may have an optional avatar stored through Laravel Storage; only its path is stored in the database.
- Customers may maintain multiple shipping addresses. The first address becomes default automatically. A customer may explicitly create another default address or switch the default through a dedicated operation; updating address details does not change default status. Only one address may be default per customer.
- Creating, switching, and deleting/promoting default addresses are transactional and serialize changes by locking the owning user row. The database also enforces at most one default address per user.
- Address create/update operations accept only explicitly allowed fields. Ownership is derived from the authenticated user's relationship; update cannot change ownership or default status. Address operations verify ownership through that relationship.
- If the default address is deleted while other addresses remain, the oldest remaining address (by `created_at`, then `id`) automatically becomes the new default. If the last address is deleted, no default remains.
- Employees do not need customer shipping addresses.
- Orders store immutable contact and shipping snapshots. Later edits to profiles or saved addresses do not alter historical orders.
- Guest checkout stores contact/shipping details on the order and does not create a customer address record.
- A guest order may be claimed once by a registered account only after its email is verified and matches the order email. Claiming must be concurrency-safe.
- Email changes require re-authentication and verification of the new address. The old address remains canonical until verification succeeds.
- Password changes require the current password. Password reset uses a one-time email link. Both operations revoke existing API tokens.
- Customer account deletion is a request-based process; legally necessary order, payment, return, and audit records are retained while unnecessary personal data is removed or anonymized. Employees cannot self-delete.

## Roles and Warehouse Access

- A user may have multiple roles and direct permissions. Effective permissions are the union of role and direct permissions; explicit deny rules are not part of V1.
- Initial roles include `admin`, `warehouse_manager`, `warehouse_staff`, `order_manager`, and `customer`.
- Administrators have global warehouse access. Other employees are limited to warehouses to which they are assigned.
- Warehouse assignments do not create per-warehouse permission overrides in V1.
- Users cannot grant themselves roles or permissions.

## Products and Inventory

- A product may have stock in multiple warehouses; each product/warehouse pair has one stock balance.
- Stock is tracked as physical `on_hand`, `reserved`, `quarantined`, and `damaged` quantities.
- Available quantity is `on_hand - reserved - quarantined - damaged`.
- Reservations do not reduce physical `on_hand`. Shipping reduces both `on_hand` and `reserved`.
- Every stock-changing operation creates an immutable inventory movement. Corrections are new movements.
- Transfers have one source and one destination. Source stock is deducted on dispatch; destination stock is added only on physical receipt. Partial receipts and explicit shortage reconciliation are supported.

## Checkout, Orders, and Fulfillment

- Both registered customers and guests can place orders.
- Registered customers must have verified email before account-based checkout. Guests are not required to register or verify email.
- Each order is allocated to exactly one warehouse. The system selects the nearest warehouse able to fulfill every item in full.
- If the nearest candidate loses sufficient stock to a concurrent operation, the system may try the next eligible warehouse. Reservations for an order succeed atomically or not at all.
- Order placement selects the warehouse, reserves all items, and confirms the order within one database transaction.
- Orders support partial shipments. Only quantities physically leaving the warehouse are marked shipped and deducted from stock.
- Unshipped quantities remain reserved until shipped or cancelled.
- Partial/full cancellation applies only to unshipped quantities. Shipped quantities are handled through Returns, not ordinary cancellation.
- Order states and payment states are separate lifecycles.

## Reservation Expiration

- The default reservation timeout is 20 minutes and is configurable.
- It applies only to online-payment orders awaiting payment confirmation.
- COD reservations do not expire through this timeout.
- After online payment is confirmed, reservations remain until shipment or cancellation.
- An unpaid online order that expires is cancelled and its reservations are released transactionally.
- Late payment confirmation after expiry follows an explicit recovery/refund path and must not silently re-reserve stock.

## Payments and Money

- Supported methods are Cash on Delivery (COD) and an online payment gateway.
- Payment attempts, webhook events, collections, and refunds are recorded and processed idempotently.
- Monetary calculations use integer minor units or an explicitly fixed-precision representation; floating-point arithmetic is not used.
- Order-level discounts are allocated proportionally to line gross values, with deterministic largest-remainder rounding. Item discount/net values are snapshotted.
- Taxes are not enabled in V1. Historical orders must never be recalculated using current catalog prices or future tax settings.
- Online payment includes the shipping fee at initial payment.
- COD shipping fee is collected with the first shipment only.
- COD collection is recorded per shipment. If the entire COD order is cancelled before any shipment, no COD collection is due.
- Cancelling unshipped COD quantities reduces the amount still due; it does not create a COD refund.
- Full cancellation before any shipment refunds the full online amount collected, including shipping.
- Cancellation of remaining unshipped items after shipment refunds only the cancelled item value; shipping is not refunded for that cancellation.
- Return-related refunds are initiated only through the Returns workflow.

## Shipments and Order Status

- A shipment may contain part of an order. Multiple shipments may fulfill one order.
- Total shipped quantity for an order item cannot exceed ordered quantity minus cancelled quantity.
- A shipment operation validates quantities and reservations, deducts physical stock, releases matching reservations, creates inventory movements, and updates order state atomically.
- An order is `partially_shipped` when some active quantities have shipped and active unshipped quantities remain.
- An order is `shipped` when all non-cancelled quantities have shipped, even if some quantities were cancelled.
- An order becomes `delivered` when all shipped quantities are delivered and no active unshipped quantities remain.
- If every quantity is cancelled before any shipment, the order is `cancelled`.
- Shipping value allocation uses saved net item values and deterministic residual handling across partial shipments.

## Returns

- All returns belong to the dedicated Returns module.
- Every return requires manual approval by an authorized employee; no automatic eligibility or approval rules are applied in V1.
- Partial and full returns are supported.
- Returned goods must be received and inspected before inventory disposition.
- Inspected quantities are classified as available, quarantined, or damaged.
- Returns coordinates with Payments for approved refunds.

## Auditability

- Sensitive operational actions are audited with actor (or system actor), event, entity, relevant old/new values, metadata, IP/user agent where appropriate, and timestamp.
- Audit history is append-only. Passwords, tokens, and other secrets are never recorded.
- Sensitive operations write their audit record in the same transaction where required for consistency.
