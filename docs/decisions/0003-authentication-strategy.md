# ADR 0003: Authentication and Account Policy

- **Status:** Accepted
- **Date:** 2026-12-20

## Context

The API serves registered customers, guest checkout users, and internal employees. These groups need different account creation and access policies, while using a consistent API authentication mechanism.

## Decision

- Use Laravel Sanctum personal access tokens for API authentication.
- Use one email/password login endpoint; account type and permissions are derived by the server.
- Allow customers to self-register.
- Do not expose public employee registration. Employees are created or invited by an authorized manager.
- Support guest checkout without requiring an account.
- Require customer email verification before account-based order placement. Guest checkout is exempt.
- Require employee email verification before access to internal features.
- Keep account status separate from email verification, with `active`, `inactive`, and `suspended` states.
- Permit multiple active device tokens. Provide current-token and all-token logout behavior.
- Revoke existing tokens when an account is disabled/suspended and after password change/reset.

## Consequences

- Customer, employee, and guest flows share infrastructure without conflating their authorization rules.
- Sanctum provides a lightweight token approach appropriate for a first-party REST API.
- Account status and verification checks must be enforced consistently in middleware/policies and relevant use cases.
- Employee invitation and activation require auditable, single-use invitation tokens.

## Out of Scope

Social login, phone-based login, and SMS verification are not part of V1.