# ADR 0004: Customer Address Management

- **Status:** Accepted
- **Date:** 2026-12-20

## Context

Registered customers may need several delivery addresses. Orders must preserve the exact destination and contact details used at checkout even if a customer later edits or removes a saved address. Guests must also be able to check out without creating an account.

## Decision

- Registered customers may create, update, and delete multiple saved addresses.
- Each customer may designate one default address. The first saved address becomes the default automatically.
- Checkout preselects the default address, but the customer may choose another saved address or enter a new destination for that order.
- Guest checkout collects shipping details directly and does not create a saved address record.
- Employees do not have customer shipping addresses as part of their profile.
- Every order stores an immutable shipping/contact snapshot. Later changes to a saved address do not mutate historical order data.

## Consequences

- Customer address management is separate from order shipping snapshots.
- Checkout must validate ownership of a selected saved address.
- The one-default-address invariant must be maintained safely when changing the default address.
- Guest checkout remains independent of customer account creation.