# Inventory Management API

A production-oriented Inventory and Order Management REST API built with Laravel 12 and PHP 8.3+.

The project is developed as a practical backend engineering exercise, with an emphasis on correctness, maintainability, and production-oriented implementation.

> **Project Status:** Active Development — foundational Users and Catalog data models are being implemented and tested.

## V1 Scope

The system serves a **single company with multiple warehouses**. It supports registered customers, guest checkout, employee accounts, product catalog management, inventory operations, orders, payments, returns, notifications, and reporting.

### Core Modules

| Module | Responsibility |
|---|---|
| Authentication | Login, registration, email verification, password lifecycle, Sanctum tokens |
| Users & Access Control | Customer and employee accounts, roles, permissions, profiles, addresses |
| Catalog | Products, categories, and catalog data |
| Warehouses | Warehouse records, employee assignments, location data |
| Inventory | Stock balances, reservations, movements, transfers, stock condition |
| Orders | Guest and registered checkout, order lifecycle, shipments, cancellations |
| Payments | Cash on Delivery, online payments, payment attempts, collections, refunds |
| Returns | Manually approved returns, inspection, inventory disposition, refund coordination |
| Notifications | Email and queued notifications |
| Reports | Inventory, order, and operational reporting |

## Technology Stack

- PHP 8.3+
- Laravel 12
- MySQL 8
- Redis
- Laravel Sanctum
- PHPUnit
- Docker & Docker Compose
- Git & GitHub

Infrastructure components will be introduced incrementally.

## Architecture

The application follows a **Modular Monolith** architecture. Each module owns its business rules and data responsibilities. Modules interact through explicit application services and events where appropriate.

Critical workflows remain synchronous and transactional when atomicity is required. Non-critical work, such as notifications, is dispatched after a successful database commit.

Microservices and multi-tenancy are out of scope for V1.

See:
- [Architecture Overview](docs/architecture/overview.md)
- [Module Boundaries](docs/architecture/module-boundaries.md)
- [Business Rules](docs/architecture/business-rules.md)
- [Architecture Decisions](docs/decisions/)

## Key Engineering Concerns

- Normalized relational schema, constraints, and indexing.
- Transactions, row-level locking, and concurrency control.
- Safe stock reservation and inventory movement history.
- Idempotent order and payment operations.
- Secure payment gateway webhooks and refund handling.
- Partial shipments, cancellations, and returns.
- Queues, after-commit dispatch, and reliable event processing.
- Authorization, auditability, validation, and automated tests.
- Query efficiency and API consistency.

## Project Structure

Business modules live under `app/Modules`. Each module receives only the components needed by its use cases; unnecessary layers are avoided.

```text
app/
└── Modules/
    ├── Users/
    ├── Catalog/
    ├── Warehouses/
    ├── Inventory/
    ├── Orders/
    ├── Payments/
    ├── Returns/
    ├── Notifications/
    └── Reports/
```

## Local Development

### Requirements

- PHP 8.3+
- Composer
- MySQL 8 (planned local infrastructure)
- Redis (planned local infrastructure)

### Installation

```bash
git clone https://github.com/ALI2ALHMWI/inventory-management-api.git
cd inventory-management-api
composer install
cp .env.example .env
php artisan key:generate
```

Configure the database and cache/queue settings in `.env`, then run:

```bash
php artisan migrate
php artisan serve
```

Run tests:

```bash
php artisan test
```

> The Docker-based MySQL and Redis development environment is part of the upcoming setup work. The commands above describe the Laravel application setup and may require environment configuration to match the current local stage.

## Development Roadmap

- [x] Initialize Laravel 12 and PHP 8.3 project.
- [x] Initialize Git and GitHub repository.
- [x] Establish initial module-oriented application structure.
- [x] Document initial architecture and V1 business decisions.
- [x] Design and implement initial Users and Catalog database tables.
- [x] Implement and test Users profile/address and Catalog Eloquent models/relationships.
- [ ] Add Docker Compose with MySQL 8 and Redis.
- [ ] Implement authentication and authorization.
- [ ] Implement Catalog business logic and APIs.
- [ ] Implement warehouse management.
- [ ] Implement inventory, reservations, and transfers.
- [ ] Implement orders, shipments, and cancellations.
- [ ] Implement payments, collections, and refunds.
- [ ] Implement returns.
- [ ] Add notifications, queues, and reporting.
- [ ] Expand automated tests and production-readiness work.
- [ ] Add CI/CD and deployment documentation.

## Testing

PHPUnit is used through Laravel's testing framework. Tests are added alongside each module and cover business rules, API behavior, authorization, edge cases, and data consistency.

The current local test suite passes with 32 tests and 74 assertions. Pint is used for code style.

## License

No license has been selected yet.
