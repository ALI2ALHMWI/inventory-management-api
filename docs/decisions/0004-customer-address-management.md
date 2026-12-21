# ADR 0004: Customer Address Management

- **Status:** Accepted
- **Date:** 2026-12-20

## Context

Registered customers may need several delivery addresses. Orders must preserve the exact destination and contact details used at checkout even if a customer later edits or removes a saved address. Guests must also be able to check out without creating an account.

## Decision

- Registered customers may create, update, and delete multiple saved addresses.
- Each customer may designate one default address. The first saved address becomes the default automatically.
- When a customer's default address is deleted and other addresses remain, the oldest remaining address is promoted to default automatically. "Oldest" is determined by `created_at` ascending, with the smallest `id` as a deterministic tie-breaker.
- Deleting a default address and promoting its replacement must happen in one database transaction. Application logic must lock the owning user row while enforcing the one-default-address invariant.
- Country is stored as an ISO 3166-1 alpha-2 code (for example, `SY` or `NL`), not as a localized display name.
- Latitude and longitude are nullable `DECIMAL(10, 7)` values to retain fixed decimal precision.
- MySQL enforces at most one default address per user through a stored generated nullable column derived from `user_id` and `is_default`, protected by a unique index.
- Physical user deletion cascades to saved addresses; soft deletion leaves the address rows intact.
- Checkout preselects the default address, but the customer may choose another saved address or enter a new destination for that order.
- Guest checkout collects shipping details directly and does not create a saved address record.
- Employees do not have customer shipping addresses as part of their profile.
- Every order stores an immutable shipping/contact snapshot. Later changes to a saved address do not mutate historical order data.

## Consequences

- Customer address management is separate from order shipping snapshots.
- Checkout must validate ownership of a selected saved address.
- The one-default-address invariant is enforced by the database and must also be maintained safely by transactional application logic when creating the first address, changing the default address, or deleting the current default address.
- The generated-column constraint is MySQL-specific and should be reconsidered if the database engine changes.
- Guest checkout remains independent of customer account creation.
