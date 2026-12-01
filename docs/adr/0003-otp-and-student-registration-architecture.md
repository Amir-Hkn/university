# ADR-003 — OTP and Student Registration Architecture

## Status

Proposed

## Context

The University application supports public student registration and mobile OTP authentication.

The existing Identity and Authorization schema provides OTP challenges, unique mobile identifiers, account statuses, and mandatory primary roles.

The application must prevent OTP replay, brute-force attacks, duplicate registration, unauthorized role assignment, and concurrent challenge consumption.

## Decision

### OTP Generation and Storage

- Generate six-digit OTP codes using a cryptographically secure random number generator.
- Store only an HMAC-SHA256 secret verifier.
- Use a dedicated secret key managed through environment configuration.
- Bind each verifier to its challenge context, destination, purpose, and code using an unambiguous representation.
- Use constant-time comparison when verifying OTP codes.
- Never expose OTP codes in public API responses or application logs.

### OTP Lifecycle

An OTP challenge may be issued, consumed, expired, or invalidated.

The initial configurable security policy is:

| Policy | Default |
|---|---|
| OTP length | 6 digits |
| Expiration | 120 seconds |
| Resend cooldown | 60 seconds |
| Maximum attempts per challenge | 5 |
| Maximum sends per destination | 5 per hour |
| Maximum sends per IP | 20 per hour |
| Maximum verification requests per IP | 30 per minute |

Resending a challenge invalidates the previous applicable challenge.

Consumed and invalidated challenges must have their secret verifiers removed.

Expired challenges must not be accepted.

Failed verification attempts must persist even when authentication or registration is rejected.

### SMS Provider

SMS delivery must use a provider contract and dependency injection.

Development and automated tests may use fake or recording providers.

Production must require an explicitly configured real provider and must fail closed when no valid provider is available.

External provider calls must not hold open database transactions.

### Student Registration

Public registration is restricted to the Student role.

The server resolves the Student role independently of client-provided input.

A user account must not be created before successful mobile OTP verification.

Account creation, role assignment, mobile verification, and successful OTP consumption must occur within one database transaction.

The database unique constraint on mobile numbers remains the final integrity guarantee against duplicate accounts.

Mobile verification does not imply academic identity approval.

The proposed initial credential flow is mobile-first registration. Password setup may be supported independently, while email binding requires an explicit verification policy.

### Concurrency and Security

Use database transactions and row-level locking to prevent concurrent consumption of the same OTP challenge.

Serialize applicable challenge issuance and resend operations to prevent conflicting active challenges and cooldown bypass.

Apply rate limiting by normalized destination and IP address.

Avoid account enumeration through public authentication and registration responses.

OTP challenges must be isolated by context and purpose.

Registration challenges must not be accepted for login.

### Testing

Automated tests must accompany implementation.

Test coverage must include:

- OTP generation and secret verification.
- Challenge expiration.
- Incorrect OTP attempts.
- Maximum attempt limits.
- Resend cooldown and invalidation.
- Replay prevention.
- Purpose and context isolation.
- SMS provider failure.
- Duplicate student registration.
- Unauthorized role injection.
- Transaction rollback.
- Concurrent challenge issuance.
- Concurrent OTP consumption.
- Rate-limit enforcement.
- Frontend registration behavior.

PostgreSQL must be used for database constraint and concurrency tests.

## Consequences

The application gains a provider-independent OTP foundation, atomic student registration, and explicit security boundaries.

Additional complexity is introduced through challenge lifecycle management, transaction coordination, provider abstraction, and concurrency controls.

Real SMS delivery requires a separately configured production provider.

## References

- BR-IDN-001
- BR-IDN-002
- BR-IDN-003
- BR-AUT-002
- Identity and Authorization Domain Model
- Hybrid Authentication Architecture
