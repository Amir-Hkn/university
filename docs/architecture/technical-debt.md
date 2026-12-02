# University — Technical Debt Register

## Active items

| ID | Description | Priority | Target |
|---|---|---|---|
| TD-001 | Add Laravel Pint to the Backend CI workflow | Medium | Before the portfolio release |
| TD-002 | Remove the migration lifecycle test's dependency on the hardening migration being the latest migration | Medium | Before extending the database schema |
| TD-003 | Validate database indexes using representative workloads and EXPLAIN ANALYZE | Medium | Database performance phase |

## Management rules

- Each item must have a clear description and target resolution phase.
- Technical debt must be reviewed before release.
- Security vulnerabilities must not be deferred as ordinary technical debt.
- Resolved items must include implementation and verification evidence.
- New functionality must include appropriate automated tests.

# University — Technical Debt & Outstanding Issues

## Purpose

This document tracks known technical debt, outstanding issues, external blockers, and planned follow-up work throughout the University project.

## Tracking Policy

- Every item must have a unique identifier, priority, status, target milestone, and closure criteria.
- Known issues must not be silently ignored or marked as resolved without verification.
- Technical debt must be reviewed before relevant phase completion and release approval.
- All implementation changes must follow the mandatory test-as-you-build policy.
- Planned features are tracked separately from technical debt.

## Priority Levels

| Priority | Definition |
|---|---|
| P0 | Critical security or release blocker |
| P1 | High-priority engineering issue |
| P2 | Medium-priority improvement |
| P3 | Low-priority or conditional improvement |

## Outstanding Issues

### Phase 01.04 — OTP Foundation & Student Registration

| ID | Issue | Priority | Status | Target |
|---|---|---|---|---|
| OI-001 | Incomplete production authentication environment configuration | P1 | Open | Before Phase 01 completion |
| OI-002 | Missing dedicated pre-merge Docker validation job | P1 | Open | Before next functional PR merge |
| OI-003 | Missing automated browser E2E coverage | P1 | Open | Before Phase 01 completion |
| OI-004 | Local Docker Hub HTTP 403 restriction | P2 | Externally Blocked | When registry access is restored |

## Technical Debt and Security Risks

| ID | Description | Priority | Status | Target |
|---|---|---|---|---|
| TD-001 | Potential OTP account enumeration through response timing | P0 | Open | Before public OTP authentication |
| TD-002 | Deployment-specific trusted proxy configuration | P0 | Open | Before public deployment |
| TD-003 | Missing long-term OTP challenge retention policy | P1 | Open | Phase 11, before public deployment |
| TD-004 | PostgreSQL atomic rate limiter performance benchmarking | P2 | Open | Phase 05 |
| TD-005 | SMS delivery reliability and asynchronous processing review | P2 | Open | Real SMS provider integration |
| TD-006 | Frontend countdown clock synchronization | P3 | Open | Phase 05 |
| TD-007 | Local SMS sandbox concurrency limitations | P3 | Accepted for current scope | When parallel sandbox testing is required |

## Closure Criteria

| ID | Required Evidence |
|---|---|
| OI-001 | Correct build-time and runtime configuration, with successful authentication in a production-like environment |
| OI-002 | Production Docker validation job runs successfully before merge and is enforced by branch protection |
| OI-003 | Automated E2E tests cover successful registration, OTP login, logout, and protected navigation |
| OI-004 | Successful local production Docker image build |
| TD-001 | Timing measurements with the real provider and validated mitigation of material timing differences |
| TD-002 | Deployment-specific proxy configuration and verified IP spoofing protection |
| TD-003 | Documented retention period, automated cleanup, and regression tests |
| TD-004 | Reproducible load benchmark, latency measurements, and database performance analysis |
| TD-005 | Tested provider timeout, failure handling, retry policy, and delivery consistency |
| TD-006 | Improved server/client time alignment and countdown regression tests |
| TD-007 | Isolated test destinations or contexts and atomic retrieval for parallel testing |

## Planned Follow-up Features

| ID | Feature | Target |
|---|---|---|
| PF-001 | Student identity verification workflow | Phase 01.05 |
| PF-002 | Identity-based student access restrictions | Phase 01 |
| PF-003 | Password recovery and credential management | Phase 01 |
| PF-004 | Teacher account provisioning | Phase 01 |
| PF-005 | Staff permissions and program scopes | Phase 01 |
| PF-006 | Real SMS provider integration | External integration |
| PF-007 | Production scheduler infrastructure | Phase 11 |
| PF-008 | SMS monitoring and alerting | Phase 11 |

## Release Restrictions

Public OTP-based registration and authentication must not be enabled until the applicable security, provider, authorization, configuration, and operational prerequisites are satisfied.

The local SMS sandbox must remain restricted to local development.

Successful CI builds, manual browser tests, and staging smoke tests do not independently establish production readiness.

## References

- ADR-003 — OTP and Student Registration Architecture
- University Development Roadmap
- Pull Request #22: https://github.com/Amir-Hkn/university/pull/22
- CI/CD Run: https://github.com/Amir-Hkn/university/actions/runs/46709802378

## Resolved Items

No items have been closed at the initial registration of this backlog. Move resolved items here only after their closure criteria have been verified.