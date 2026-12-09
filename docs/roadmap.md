# Roadmap

- **Current version:** 0.2.0
- **Current phase:** Stage 8 — Portfolio Packaging
- **Last updated:** 2026-12-09

The original eight-week plan has been superseded by the status below. It is kept
in Git history as the initial planning baseline, but it is no longer a source of
current status.

## Completed

| Area | Result |
|---|---|
| Simulation core | Deterministic conveyor state machine, FIFO queue, barcode validation, configurable sorting lanes, reject handling, faults and event log |
| HTTP API | FastAPI endpoints, OpenAPI/Swagger UI, structured errors, request context and control operations |
| Persistence | PostgreSQL schema, SQLAlchemy repositories, Alembic migrations and state restoration on startup |
| Operator dashboard | PHP dashboard backed by the HTTP API; desktop and mobile layouts; German localization |
| 1C integration | HTTP/JSON demo exchange with outbox, retries, exact-item lookup and polling of sorting results |
| Local deployment | Docker Compose with PostgreSQL, one-shot migrations, API health checks and isolated clone settings |
| Quality | Six CI jobs, Python unit/API tests, PostgreSQL integration tests, PHP unit and end-to-end tests, Docker build validation and Gitleaks secret scanning |
| Stage 7.0 | Read-only release audit completed on commit `155f22d` |

## Current phase — Stage 8

| Step | Scope | Status |
|---|---|---|
| 7.0 — Read-only audit | Repository, documentation, security boundaries and demo inventory review | Completed |
| 7.1 — Documentation & architecture | Architecture, 1C contract, roadmap, requirements note and README synchronization | Completed |
| 7.2 — Demo materials | Final screenshot set and a 2–3 minute demonstration video | Completed |
| 7.3 — Release verification | Secret scanning, license and package metadata review, version review and final regression | Completed |
| 8.0 — Portfolio packaging | Repository metadata, public demo link, release notes, `v0.2.0` and clean-clone validation | Planned |

## Release criteria

- Architecture and integration documents match the implemented system.
- English and Russian READMEs agree on setup, tests, Docker, PHP and 1C.
- The final screenshot set demonstrates the dashboard, inventory, simulator, API
  and Docker/PostgreSQL status.
- A short demonstration video follows the agreed scenario.
- Repository history is checked for accidentally committed secrets and local
  artifacts.
- GitHub metadata is complete: description, homepage, topics and CI badges.
- The LICENSE file and Python package metadata declare MIT; GitHub's automatic
  license classification is informational.
- The default branch, branch protection and release tag are decided before
  publication.
- All six CI jobs pass on the release commit.
  GitHub Actions provides the authoritative CI status.
- The version remains `0.2.0` until all release criteria are reviewed; no
  automatic `1.0.0` designation.

## Explicitly out of scope

- Control of real conveyors, motors, sensors, PLCs or industrial equipment.
- Direct PostgreSQL access from the PHP dashboard or 1C.
- Production authentication, TLS termination, public API exposure or
  multi-tenant access.
- A claim of industrial safety certification.
- Horizontal scaling of the in-memory simulator without a new state-ownership
  design.

## Historical baseline

The original document described an eight-week learning plan with separate weeks
for the simulation core, API, PostgreSQL, dashboard, PHP, 1C, quality and the
portfolio release. Those items are now implemented or superseded by the stages
above. The current architecture is documented in
[`architecture.md`](architecture.md), and the 1C exchange contract is in
[`integration-1c.md`](integration-1c.md).
