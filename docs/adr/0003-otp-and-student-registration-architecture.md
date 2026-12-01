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

### Registration Transaction and Duplicate Handling

Student registration owns the outer database transaction.

Invalid OTP submissions return a rejected result without throwing an exception, allowing failed verification attempts to be committed.

Successful OTP consumption and student account creation are coordinated within the same transaction.

Unexpected account provisioning failures must roll back successful OTP consumption.

Duplicate registration must not return, authenticate, modify, or change the role of an existing account.

If a valid registration OTP is submitted for an existing mobile number, registration is rejected and the OTP remains consumed.

The database unique constraint on mobile numbers is the final integrity guarantee against concurrent duplicate registration.

A nested transaction with a savepoint isolates user insertion failures caused by concurrent duplicate registration.

Initial student accounts are mobile-only. Name, email, and password remain nullable until the applicable onboarding and credential-management workflows are implemented.

Successful mobile registration does not grant academic identity approval or unrestricted student dashboard access.

## References

- BR-IDN-001
- BR-IDN-002
- BR-IDN-003
- BR-AUT-002
- Identity and Authorization Domain Model
- Hybrid Authentication Architecture

### Mobile OTP Authentication

Mobile OTP authentication supports both stateful web sessions and stateless mobile token authentication.

Only active accounts with verified mobile numbers are eligible for real login OTP issuance.

Public login OTP requests for nonexistent or ineligible accounts create invalidated decoy challenges without a user reference or secret verifier.

Real and decoy challenges participate in the same destination cooldown and hourly issuance limits.

Public login issuance responses must not disclose account existence or eligibility through response status or response structure.

Login OTP delivery failures invalidate the affected challenge while preserving the generic public response.

Login verification must validate the challenge purpose, destination, account binding, expiration, and attempt limits.

Account eligibility must be checked again during authentication.

Stateless authentication coordinates OTP consumption, access token creation, and refresh token creation within the same database transaction.

Stateful authentication establishes and regenerates the web session after successful OTP consumption.

Registration and login share HTTP OTP issuance and verification rate limits.

Successful OTP authentication does not imply academic identity approval or unrestricted access to student features.

Response timing, production SMS observability, and cross-workflow concurrency require additional security review before production deployment.


### OTP Security Hardening and Concurrency

OTP HTTP rate limiting uses PostgreSQL-backed atomic fixed-window counters for issuance and verification.

Rate limit admission and counter modification are performed through one atomic SQL statement. All application instances must share the same database, rate limit policy, application key, and synchronized clocks.

IP identifiers are pseudonymized using HMAC before persistence.

OTP issuance and verification must fail closed when challenge persistence fails or is cancelled by model events.

Expired nonterminal OTP challenges are invalidated and their secret verifiers are removed through scheduled maintenance. Expired IP counters are deleted.

OTP challenge history must be retained for at least the applicable destination rate limit window. Long-term retention requires a separate data retention policy.

SMS provider failures generate sanitized operational events without exposing OTP codes, mobile numbers, secret verifiers, credentials, or raw provider exception payloads.

Concurrent login, resend, verification, and rate limit operations must preserve database security invariants.

Trusted proxies must be configured according to the actual deployment topology.

Production deployment remains blocked until a real SMS provider, timing-side-channel review, scheduler infrastructure, and student identity-based authorization restrictions are completed.

### Local OTP Sandbox

Manual browser integration testing uses a dedicated local-only SMS sandbox provider.

The sandbox is restricted to a designated synthetic mobile number. OTP messages are temporarily encrypted and stored in an isolated cache.

OTP retrieval is available exclusively through a local Artisan command.

The sandbox must not expose OTP codes through HTTP responses, application logs, or public debugging endpoints.

The sandbox provider must reject execution outside the local environment.

### Frontend Integration

Student registration and OTP authentication use the existing stateful Sanctum authentication architecture.

The frontend supports mobile-only accounts, nullable user names, Persian and Arabic digit normalization, OTP expiration, resend cooldown, and duplicate submission prevention.

Successful registration does not automatically authenticate the student.

Successful authentication does not imply academic identity approval.

### Deployment Validation

Production Docker image validation must run before merging the OTP foundation into development.

A successful image build and guest-page smoke test do not establish production authentication readiness.

Production authentication requires correctly configured build-time and runtime environment variables, a real SMS provider, scheduler infrastructure, trusted proxies, timing-side-channel review, and identity-based authorization.

Local Docker build verification is temporarily blocked by a Docker Hub HTTP 403 response. GitHub-hosted CI provides an alternative build validation environment.