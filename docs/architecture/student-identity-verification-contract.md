# Student Identity Verification — Architecture Contract

- **Phase:** 01.05 — Student Identity Verification
- **Architecture:** Modular Monolith
- **Status:** Proposed for review
- **Related rules:** BR-IDN-004, BR-IDN-005, BR-IDN-006, BR-IDN-007, BR-IDN-008, BR-AUT-001, BR-AUT-002, BR-AUT-003
- **Related documents:** [Business Rules](../requirements/business-rules.md), [Identity & Authorization Domain Model](identity-authorization-domain-model.md)

## 1. Purpose

Define the business invariants, lifecycle, authorization boundaries, security requirements and architectural responsibilities of the student identity verification workflow.

Authentication, account availability, mobile verification and identity verification are independent concepts.

## 2. Domain Model

The implementation shall reuse the existing domain models:

- IdentityVerificationCase
- VerificationDocument
- ProviderMatchResult
- VerificationReview

IdentityVerificationCase is the aggregate root of the verification workflow.

The existing domain enums and database schema shall be reused unless a demonstrated business or integrity requirement requires a reviewed change.

## 3. Verification Lifecycle

Supported states:

- draft
- submitted
- approved
- rejected

Allowed transitions:

| Current state | Target state | Actor |
|---|---|---|
| draft | submitted | Student |
| submitted | approved | Authorized Education staff |
| submitted | rejected | Authorized Education staff |

Approved and rejected cases are terminal.

Students may modify only their own draft cases.

Submitted cases and their associated identity facts and documents must remain immutable through student-facing operations.

A student must not have multiple active verification cases simultaneously.

Proposed resubmission policy: rejection permits the creation of a new draft case without modifying previous cases, evidence or review history.

## 4. Required Verification Data

Submission requires:

- Valid national ID.
- Valid birth date.
- Verified mobile number.
- National ID image.
- Latest diploma image.
- Valid requested academic program, subject to approval of OD-001.

The submitted mobile number must originate from the authenticated user's verified account rather than arbitrary client input.

National IDs must be represented as strings to preserve leading zeros.

Format validation must not be interpreted as proof of identity.

## 5. Academic Program Routing

Proposed resolution of OD-001:

The requested academic program determines the Education program scope responsible for reviewing the verification case.

Requesting a program does not establish academic membership.

Academic membership activation remains the responsibility of the Academic module.

## 6. Identity Provider

Application workflows shall depend on an identity-provider interface rather than a concrete external provider.

Supported implementations:

- Fake identity provider for development and automated testing.
- API.ir identity provider, subject to verified credentials and service availability.

Supported outcomes:

- matched
- mismatched
- unavailable
- error

The absence of a provider result represents an unchecked case.

Provider outcomes are independent of verification case status.

A case may be submitted before matching is completed, but approval requires valid matching evidence and authorized manual document approval.

Provider results must correspond to the identity facts of the submitted case. Relevant changes invalidate previous matching evidence.

Simulated results must be explicitly identified and must never establish real identity assurance in production.

Provider failures must not silently bypass verification requirements.

## 7. Student Authorization

Until identity verification is approved, students may access only:

- Their own read-only profile.
- Their own verification status.
- Permitted identity verification workflow operations.
- Logout.

Academic, financial, commerce, publication and other restricted dashboard capabilities must remain inaccessible.

Rejected students may correct verification data through a new draft under the proposed resubmission policy.

General profile editing remains restricted until approval under the proposed conservative access policy.

Backend authorization is authoritative.

Frontend route protection and navigation restrictions must reflect backend authorization decisions.

## 8. Education Authorization

Education operations require:

- An authenticated and active account.
- The Education role.
- The applicable permission grant.
- A valid program scope matching the requested program.
- A valid case state for the requested operation.

Permissions and program scopes must apply to the same resource and operation.

Access shall be denied by default.

No implicit authorization shall be granted to CMS administrators, Support, Store Management, Teachers or unrelated Education staff.

## 9. Document Security

Identity documents must be stored on private storage.

Public storage URLs and unauthenticated document access are prohibited.

Document access requires resource-level authorization.

Uploaded documents must undergo server-side validation of size, allowed type and image content.

Storage identifiers must be generated by the application.

Storage paths, sensitive identity fields and internal provider references must not be exposed through ordinary API responses.

Production document storage must persist across container replacement and deployment.

The retention and deletion policy must be defined before live production use.

## 10. Transaction Management and Concurrency

Database constraints and transactional state transitions must preserve domain invariants.

Submission and review operations must validate the current state inside the transaction.

Row-level locking shall protect operations where concurrent requests could violate verification invariants.

Concurrent reviewers must not overwrite final decisions.

A final decision and its corresponding review record must be persisted atomically.

External HTTP requests and file uploads must not execute inside long-running database transactions.

Provider results must be revalidated against the case state and identity facts before persistence or final approval.

File storage failures must be handled without leaving inconsistent database references.

## 11. Auditability

Review records must preserve:

- Verification case reference.
- Reviewer identity.
- Decision.
- Relevant reason.
- Review timestamp.

Rejection requires a reason.

Approval reasons are optional under the proposed policy.

Previous final decisions must not be silently overwritten.

Sensitive identity data, documents, credentials and raw provider payloads must not be included in ordinary application logs.

## 12. Architecture Boundaries

Controllers coordinate HTTP requests and responses.

Form Requests handle request validation and applicable request authorization.

Application actions and services coordinate business workflows.

Policies enforce resource-level authorization.

Domain models and application operations preserve business invariants.

Provider adapters encapsulate external identity services.

API Resources expose explicit response fields.

Frontend components must not implement authoritative business rules.

## 13. Testing Requirements

Automated tests must accompany implementation changes.

Required coverage includes:

- Verification lifecycle transitions.
- Required identity data and document validation.
- Student ownership restrictions.
- Education permission and program scope enforcement.
- Private document access.
- Provider matching, mismatch and failure handling.
- Simulated provider restrictions.
- Stale matching evidence.
- Duplicate active case prevention.
- Concurrent submission and review.
- Review history preservation.
- Restricted student dashboard access.
- Frontend verification forms and route protection.

Concurrency guarantees must be tested using PostgreSQL where database-specific locking or constraints are involved.

Automated tests and CI must not depend on real identity documents or live provider credentials.

## 14. Outstanding Decisions

- Approval of initial academic program routing.
- Approval of rejected-case resubmission behavior.
- Final profile-editing restrictions after rejection.
- Exact file size and allowed image formats.
- Document retention and deletion policy.
- Provider retry and rate-limiting configuration.
- Live API.ir credentials and integration validation.

Outstanding decisions must be resolved before implementing or releasing the affected capabilities.