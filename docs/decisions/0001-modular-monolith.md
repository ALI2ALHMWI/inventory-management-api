# ADR 0001: Use Modular Monolith Architecture

- **Status:** Accepted
- **Date:** 2026-12-20

## Context

The Inventory and Order Management API is a single-company application that must support several business domains, including users and access control, catalog, warehouses, inventory, orders, payments, returns, notifications, and reporting.

The system needs clear domain boundaries and maintainable code without introducing the operational complexity of distributed services before it is justified.

## Decision

Build the application as a **Modular Monolith** within one Laravel application and one deployable unit.

Each module owns its business rules and data access responsibilities. Modules communicate through explicit application services and events where appropriate. Cross-module database transactions are allowed when required to preserve business atomicity, while ownership of each domain's data and rules remains clear.

Critical operations such as stock reservation and order confirmation execute synchronously within application services and database transactions. Non-critical work, such as notifications, is dispatched after the transaction commits.

## Consequences

### Positive

- Clear business boundaries without distributed-system overhead.
- Straightforward local development, deployment, and debugging.
- Transactions can protect workflows that span modules.
- Modules can evolve independently within the application structure.

### Trade-offs

- Module boundaries must be enforced by code review and conventions.
- Poorly controlled dependencies can create a tightly coupled monolith.
- A future extraction into separate services would require deliberate redesign.

## Out of Scope

Microservices, separate databases per module, and distributed transactions are not part of V1.
