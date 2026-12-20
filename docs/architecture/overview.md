# Architecture Overview

## 1. Architectural Style

The application follows a **Modular Monolith** architecture: one Laravel application, one deployable unit, and clearly defined business modules.

The system is designed for a single company operating multiple warehouses. Multi-tenancy and microservices are outside V1 scope.

## 2. Business Modules

| Module | Ownership |
|---|---|
| Authentication | Registration, login, verification, password lifecycle, API tokens |
| Users & Access Control | User profiles, employee/customer account lifecycle, roles, permissions, invitations, customer addresses |
| Catalog | Products, categories, and catalog rules |
| Warehouses | Warehouse records, location data, employee-to-warehouse assignments |
| Inventory | Stock balances, reservations, movements, transfers, and stock condition |
| Orders | Checkout, order items, order lifecycle, shipments, cancellations |
| Payments | Payment attempts, gateway integration, COD collections, payment state, refunds |
| Returns | Return requests, manual approval, receipt, inspection, disposition workflow |
| Notifications | Notification delivery and queued notification work |
| Reports | Operational and analytical read models/reports |

Each module owns its business rules and is the authoritative place for changes to its data.

## 3. Module Structure

Modules live under `app/Modules`. Components such as Models, Controllers, Requests, Resources, Services, Actions, Events, and Listeners are introduced when a use case needs them. The project does not require every module to have every layer.

HTTP controllers should remain thin: validate through Form Requests, authorize through Policies/Gates, delegate use cases to the owning module, and return API Resources or consistent responses.

## 4. Module Ownership and Collaboration

A module must not casually update another module's tables or bypass its business rules.

Cross-module workflows use explicit application services or other documented boundaries. A database transaction may span modules when required to guarantee atomic business behavior; this does not transfer data ownership.

Examples:
- Orders requests Inventory to select a warehouse and reserve stock.
- Shipment execution coordinates Orders and Inventory so shipped quantities, reservations, stock balances, and movements remain consistent.
- Returns coordinates with Inventory for inspected stock disposition and with Payments for approved refunds.
- Notifications are dispatched after the transaction that produced the event commits.

## 5. Consistency and Asynchronous Work

Critical business operations execute synchronously when the caller needs an immediate, consistent result. Examples include order placement with stock reservation, shipment confirmation, and payment state transitions.

Non-critical work, such as sending email, may run through Laravel Queues. Dispatch such work after the database transaction commits. A Transactional Outbox may be introduced where reliable publication across a database commit and external processing is required.

## 6. Core Business Shape

- A product can be stocked in multiple warehouses.
- An order is fulfilled by exactly one warehouse in V1.
- Warehouse selection considers distance and the ability to fulfill every item.
- Orders support partial shipments and partial cancellation of quantities not yet shipped.
- Returns are handled only through the Returns module and require manual approval.
- Payments support Cash on Delivery and an online payment gateway.
- Guest checkout is supported; guest orders retain immutable contact and shipping snapshots.

## 7. Infrastructure

The target stack is:
- MySQL 8 for relational persistence.
- Redis for cache and queue infrastructure where appropriate.
- Laravel Sanctum for API token authentication.
- Laravel Queues and Scheduler for asynchronous and scheduled work.
- Docker Compose for a reproducible development environment.
- PHPUnit for automated testing.

Infrastructure is introduced incrementally and should not be represented as configured until it is actually added.

## 8. Architectural Principles

1. Explicit ownership of business data and rules.
2. High cohesion and controlled coupling.
3. Transactions for critical invariants.
4. Authorization at the application boundary and within sensitive use cases.
5. Auditable changes to important operational data.
6. Tests alongside implementation.
7. Avoid premature abstractions and unnecessary layers.
8. Prefer a simple modular monolith until measurable needs justify another architecture.

## 9. Current Status

The Laravel application and initial repository are in place. Architecture and V1 business decisions are documented. Database schema and infrastructure implementation are the next steps.