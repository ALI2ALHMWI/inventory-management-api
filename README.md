# Inventory Management API

A production-oriented Inventory and Order Management REST API built with Laravel 12 and PHP 8.3+.

The project focuses on practical backend engineering principles, including modular architecture, database design, inventory consistency, concurrency control, secure API development, and reliable order processing.

> **Project Status:** Active Development

## Project Goals

The goal is to build a maintainable and scalable backend system that manages products, warehouses, inventory, orders, and payments while applying real-world backend engineering practices.

This project is also a practical learning journey focused on understanding architectural decisions, implementation trade-offs, and production readiness.

## Technology Stack

### Current

- PHP 8.3+
- Laravel 12
- Composer
- Git & GitHub
- PHPUnit

### Planned

- MySQL 8
- Redis
- Laravel Sanctum
- Docker & Docker Compose
- Postman

## Architecture

The application follows a **Modular Monolith** architecture.

Each business module is organized around its own responsibilities, keeping the codebase structured and maintainable without introducing unnecessary complexity.

The architecture aims to provide:

- Clear separation of business responsibilities.
- Maintainable module boundaries.
- Reusable and testable business logic.
- Consistent database operations.
- Room for future growth without premature microservices adoption.

## Core Modules

The system is planned to include the following modules:

| Module | Responsibility |
|---|---|
| Authentication & Authorization | API authentication and access control |
| Users & Roles | User management and role-based permissions |
| Products & Categories | Product catalog management |
| Warehouses & Inventory | Warehouse management and stock tracking |
| Orders & Order Items | Order creation and lifecycle management |
| Payments | Payment processing and gateway integration |
| Notifications & Queues | Asynchronous notifications and background jobs |
| Reports & Analytics | Inventory and order reporting |

## Engineering Focus

The project emphasizes practical implementation of:

- Database normalization and indexing.
- Transactions and data consistency.
- Row-level locking and concurrency control.
- Deadlock handling and transaction retries.
- Idempotent API operations.
- Secure payment processing and webhook handling.
- Queues and asynchronous processing.
- Transactional Outbox Pattern.
- RESTful API design and consistent error handling.
- Automated testing and query optimization.

## Project Structure

The application uses a module-oriented structure inside Laravel's `app` directory.

```text
app/
└── Modules/
    ├── Users/
    │   ├── Models/
    │   ├── Services/
    │   ├── Actions/
    │   └── ...
    ├── Products/
    ├── Warehouses/
    ├── Inventory/
    ├── Orders/
    ├── Payments/
    └── ...
```

Modules will be introduced incrementally as their functionality is implemented. The structure may evolve as the project grows.

## Getting Started

### Requirements

- PHP 8.3+
- Composer
- A supported database configured in the environment

### Installation

Clone the repository:

```bash
git clone https://github.com/ALI2ALHMWI/inventory-management-api.git

cd inventory-management-api
```

Install dependencies:

```bash
composer install
```

Create your environment file:

```bash
cp .env.example .env
```

Generate the application key:

```bash
php artisan key:generate
```

Configure your database credentials in `.env`, then run:

```bash
php artisan migrate
```

Start the development server:

```bash
php artisan serve
```

Run the test suite:

```bash
php artisan test
```

## Development Roadmap

- [x] Laravel 12 project initialization.
- [x] PHP 8.3 development environment setup.
- [x] Git repository initialization.
- [x] GitHub repository setup.
- [x] Initial Users module structure.
- [ ] Project architecture documentation.
- [ ] Database schema design.
- [ ] MySQL and Redis integration.
- [ ] Docker development environment.
- [ ] Authentication and authorization.
- [ ] Product and category management.
- [ ] Warehouse and inventory management.
- [ ] Order management.
- [ ] Payment integration.
- [ ] Notifications and background processing.
- [ ] Reporting and analytics.
- [ ] Production readiness and performance optimization.

## Testing

The project uses PHPUnit through Laravel's testing framework.

Automated tests will be expanded alongside each module to cover business rules, API behavior, edge cases, and data consistency.

## License

This project is currently under development. A license will be added when the project's distribution terms are finalized.
