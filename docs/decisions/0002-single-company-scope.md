# ADR 0002: Single-Company Scope

- **Status:** Accepted
- **Date:** 2026-12-20

## Context

The V1 system manages inventory and orders for one company that operates multiple warehouses. There is no current requirement to isolate data between independent customer companies or tenants.

## Decision

V1 is a **single-company application with multiple warehouses**. We will not introduce tenant resolution, tenant middleware, or `company_id` columns solely for hypothetical multi-tenancy.

Warehouse access is handled through employee-to-warehouse assignments and authorization rules. Administrators have global warehouse access.

## Consequences

- Simpler schema, authorization, queries, and operational workflows.
- Multiple warehouses remain first-class business entities.
- If multi-company support becomes a real requirement, it will need a deliberate architecture and data migration decision.

## Out of Scope

Multi-tenancy and per-company data partitioning are not part of V1.