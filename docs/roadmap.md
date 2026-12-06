# 8-week roadmap (2–3 hours per day)

## Week 1 — simulation core
- Finish and understand the domain model.
- Add tests for state transitions, queue limits, invalid barcodes, and event ordering.
- Refine error messages and type hints.
- Record a short terminal demo.

## Week 2 — API
- Add FastAPI.
- Implement `POST /api/simulations`, `GET /api/simulations/{id}`, and `GET /api/simulations/{id}/events`.
- Add request/response schemas and API tests.
- Publish OpenAPI documentation.

## Week 3 — PostgreSQL persistence
- Add SQLAlchemy 2 and PostgreSQL driver.
- Persist simulations, items, and events.
- Add migrations with Alembic.
- Keep domain rules independent from SQLAlchemy models.

## Week 4 — operational dashboard
- Build a simple dashboard for conveyor state, queue size, processed/rejected counts, and event history.
- Add start, stop, step, reset, and inject-fault controls.
- Use safe, clearly labelled simulated data only.

## Week 5 — PHP integration
- Build a small PHP portal that consumes the Python REST API.
- Show a simulation summary and recent events.
- Add error handling for API unavailability.
- Document why the PHP portal is a separate client rather than duplicating business rules.

## Week 6 — 1C integration concept
- Define a JSON contract for items, stock movements, and sorting results.
- Create a 1C:Enterprise test configuration or extension that exchanges demo documents with a local test endpoint.
- Use synthetic product and supplier data only.
- Document the exchange and conflict/error cases.

## Week 7 — reliability and quality
- Add structured logging, validation, edge-case tests, and CI.
- Add Docker Compose for API + PostgreSQL.
- Run tests on a clean environment.
- Add architecture, data-flow, and sequence diagrams.

## Week 8 — portfolio release
- Record a 2–3 minute demo.
- Add screenshots and a detailed bilingual README (English + German).
- Add setup instructions and a sample dataset.
- Tag `v1.0.0` only after all acceptance criteria pass.
