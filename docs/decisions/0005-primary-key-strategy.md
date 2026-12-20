# ADR 0005: Primary Key Strategy

- **Status:** Accepted
- **Date:** 2026-12-20

## Context

The application uses MySQL 8 with Laravel 12 and follows a modular monolith architecture. The project needs a consistent primary-key strategy across modules and their relational tables.

## Decision

Use **BIGINT UNSIGNED AUTO_INCREMENT** as the primary key for all database tables.

In Laravel migrations, use:

```php
$table->id();
```

For foreign keys, use Laravel's matching BIGINT foreign-key helper:

```php
$table->foreignId('user_id')->constrained();
```

Do not add UUID columns by default.

## Rationale

- Keeps the schema straightforward and consistent with Laravel conventions.
- Uses compact, efficient numeric keys and indexes.
- Fits the application's single-database modular monolith architecture.
- Avoids the additional storage and indexing considerations of UUID primary keys.

## Security Considerations

Numeric identifiers are not an authorization mechanism. Every request that accesses a resource must enforce authentication and authorization through the appropriate policies or gates, and must scope records to the current user's permitted resources.

If a guest order needs secure external access, use a separate unguessable access token or an equivalent secure mechanism. The order's numeric ID or order number alone must never grant access.

## Consequences

- All primary and corresponding foreign-key columns use compatible BIGINT types.
- Internal relationships remain simple and efficient.
- Public resource access must be protected by authorization; identifier unpredictability is not relied upon.
