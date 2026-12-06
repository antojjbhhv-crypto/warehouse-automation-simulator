# Daily working plan

Target workload: 2–3 hours per day, five or six focused days per week. Keep one rest / catch-up day. A good session is 25 minutes reading/design, 80–100 minutes implementation, 20–30 minutes testing and notes.

## Week 1 — finish the simulation core

- Day 1: create the Python environment, run the demo and tests, read `engine.py`, draw the item-flow diagram.
- Day 2: document the state machine and add transition tests for start, stop, emergency stop and reset.
- Day 3: improve barcode validation and destination routing; add boundary tests.
- Day 4: add configurable destinations and queue-capacity settings; test fault behavior.
- Day 5: add sample data and a readable demo output; revise README installation steps.
- Day 6 (optional): create the public GitHub repository, push the code, add topics and a release tag.

## Week 2 — FastAPI

- Day 1: learn the required HTTP methods and define request/response examples.
- Day 2: add `POST /api/simulations` and a simulation registry.
- Day 3: add `POST /api/simulations/{id}/start`, `/step`, `/stop`, and `/reset`.
- Day 4: add `GET /api/simulations/{id}` and `/events`.
- Day 5: add validation and API tests; verify interactive docs at `/docs`.

## Week 3 — PostgreSQL

- Day 1: define tables for simulations, items and events.
- Day 2: add SQLAlchemy models and database configuration.
- Day 3: add Alembic migrations.
- Day 4: implement repositories and persist each event.
- Day 5: test persistence and restart behavior with Docker Compose.

## Week 4 — Operator dashboard

- Day 1: wire dashboard summary to the API.
- Day 2: draw conveyor and sorting lanes using HTML/CSS/SVG.
- Day 3: add state, queue and throughput indicators.
- Day 4: add start/stop/step/reset controls.
- Day 5: show events, rejected items and faults; record a first screen demo.

## Week 5 — PHP client

- Day 1: define the PHP app's role and API client.
- Day 2: display simulations and recent events.
- Day 3: display stock / item summaries.
- Day 4: add validation and API error handling.
- Day 5: add a short architecture note showing that business rules remain in Python.

## Week 6 — 1C exchange

- Day 1: define JSON formats and mapping between 1C and the simulator.
- Day 2: prepare a synthetic item catalogue and warehouse zones in a 1C test base.
- Day 3: export sample items from 1C to JSON.
- Day 4: send demo items to the API and receive sorting outcomes.
- Day 5: document duplicate messages, invalid data and retry behavior.

## Week 7 — reliability

- Day 1: add structured application logging.
- Day 2: improve edge-case and integration tests.
- Day 3: add GitHub Actions and linting.
- Day 4: add Docker Compose for API + PostgreSQL.
- Day 5: run the whole project from a clean clone and fix setup issues.

## Week 8 — portfolio release

- Day 1: complete English README and Russian companion README.
- Day 2: write a concise German project summary and vocabulary glossary.
- Day 3: capture 5–7 screenshots and draw architecture / sequence diagrams.
- Day 4: record a 2–3 minute demo and add a sample dataset.
- Day 5: check all acceptance criteria, tag `v1.0.0`, and update the main portfolio PDF.
