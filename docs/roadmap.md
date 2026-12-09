# Roadmap

- **Current version:** [0.2.1 — published](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/releases/tag/v0.2.1)
- **Current phase:** Stage 9 — Quality Hardening (completed)
- **Last updated:** 2026-12-09

The original eight-week plan has been superseded by the completed stages below.
It remains in Git history as the initial planning baseline.

## Completed

| Area | Result |
|---|---|
| Simulation core | Deterministic conveyor state machine, FIFO queue, barcode validation, configurable sorting lanes, reject handling, faults and event log |
| HTTP API | FastAPI endpoints, OpenAPI/Swagger UI, structured errors, request context and control operations |
| Persistence | PostgreSQL schema, SQLAlchemy repositories, Alembic migrations, persisted event history and state restoration on startup |
| Operator dashboard | PHP dashboard backed by the HTTP API; desktop and mobile layouts; German localization |
| 1C integration | HTTP/JSON demo exchange with outbox, retries, exact-item lookup and polling of sorting results |
| Local deployment | Docker Compose with PostgreSQL, one-shot migrations, API health checks and isolated clone settings |
| Quality | Python unit/API tests, PostgreSQL integration tests, PHP unit and end-to-end tests, Docker build validation and Gitleaks secret scanning |
| Stage 7.0 | Read-only release audit completed on commit `155f22d` |
| Stage 7.1 | Documentation and architecture synchronization |
| Stage 7.2 | Final screenshot set and demonstration video |
| Stage 7.3 | Secret scanning, license and package metadata review |
| Stage 8 | Repository metadata, public demo, release notes and `v0.2.0` portfolio release |
| Stage 9 | Persistent event history, restart recovery for `tick`/`sequence`, bounded in-memory event buffer and aligned barcode handling |

## Published release — v0.2.1

The patch release was published on 2026-12-09. [View the v0.2.1 release](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/releases/tag/v0.2.1). It contains the Stage 9 quality-hardening changes:

- Persist full event records in PostgreSQL and restore event history after API restart.
- Continue event `sequence` and simulation `tick` from persisted state.
- Read `/api/v1/events` from PostgreSQL with `since_sequence` and bounded `limit`.
- Route malformed non-empty barcodes to `REJECT` during simulator processing.
- Keep PHP and the documented 1C contract aligned with the API behavior.

## Release criteria

- Architecture and integration documents match the implemented system.
- English and Russian READMEs agree on setup, tests, Docker, PHP and 1C.
- The final screenshot set and demonstration video remain available through
  the `v0.2.0` release.
- Repository history is checked for accidentally committed secrets and local
  artifacts.
- GitHub repository metadata includes the public description and topics; CI badges link to the current `main` workflows. The optional Homepage field should point to the published `v0.2.1` release.
- The LICENSE file and Python package metadata declare MIT; GitHub's automatic
  license classification is informational.
- All six GitHub Actions jobs passed on the `v0.2.1` release commit.
  GitHub Actions provides the authoritative CI status.
- The Python package version and API version both report `0.2.1`.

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
