# Architecture

- **Status:** current implementation, v0.2.0
- **Last updated:** 2026-12-08
- **Scope:** educational software simulation of a warehouse conveyor and sorting line

This document describes the architecture that is implemented in the repository.
It is not a production industrial-control design. The simulator does not control
real conveyors, motors, sensors, PLCs or other equipment.

## 1. System context

The system has one source of business rules — the Python simulator — and two
independent HTTP clients: the PHP operator dashboard and the 1C:Enterprise demo
integration. Neither client connects to PostgreSQL directly.

```mermaid
flowchart LR
    Operator[Operator] -->|HTTP<br/>127.0.0.1:8080| PHP[PHP dashboard]
    Operator -->|Swagger UI| API[FastAPI API]
    CLI[CLI demo] --> Simulator[WarehouseSimulator]
    OneC[1C:Enterprise demo] -->|HTTP + JSON| API
    PHP -->|HTTP + JSON| API

    API --> Service[WarehouseService]
    Service --> Simulator

    Service -->|SQLAlchemy + psycopg| DB[(PostgreSQL 17)]
    Migrate[Alembic migrations] --> DB

    Compose[Docker Compose] -.-> DB
    Compose -.-> Migrate
    Compose -.-> API
```

The API is the only integration boundary. The PHP dashboard and the 1C demo
configuration use the same public HTTP contract and do not duplicate sorting or
state-transition rules.

## 2. Runtime components

| Component | Responsibility | Runtime |
|---|---|---|
| `WarehouseSimulator` | Deterministic domain model: FIFO queue, barcode validation, destination rules, conveyor state machine, fault handling and event sequencing | Python process |
| `WarehouseService` | Application layer: process-local locking, calls into the simulator, persistence of the resulting state, restore on startup | Python process |
| FastAPI application | HTTP validation, routing, error mapping, request IDs, OpenAPI/Swagger UI | Uvicorn, one worker |
| PostgreSQL persistence | Durable items, sorting operations, events, equipment status and simulation state | PostgreSQL 17 |
| Alembic | Versioned schema migrations, including a one-shot `migrate` service | Compose job |
| PHP dashboard | Operator UI: queue, status, controls, event log and inventory view; talks to the API over HTTP | PHP built-in server or PHP-FPM |
| 1C:Enterprise demo | Demonstrates item transfer, polling, retries and result storage through HTTP/JSON | 1C:Enterprise 8.3 |
| Docker Compose | Local orchestration of PostgreSQL, migrations and the API | Docker Compose |
| Structured logging | JSON events with request context in the Python API; structured logging in the PHP dashboard | stdout / PHP logger |
| GitHub Actions | Five jobs: unit tests, database integration tests, PHP tests, PHP end-to-end tests and Docker build | GitHub-hosted runners |

The 1C configuration and its report are stored under
[`docs/stage5.1.2/`](stage5.1.2/). The exchange contract is documented in
[`docs/integration-1c.md`](integration-1c.md).

## 3. Request and data flow

### Item intake

1. A client sends `POST /api/v1/items` with `item_id`, `barcode` and
   `destination_zone`.
2. FastAPI validates the payload and maps it to the domain request.
3. `WarehouseService` takes the process-local lock and calls
   `WarehouseSimulator.add_item()`.
4. The simulator validates the barcode and destination, applies the queue
   limit, updates the event sequence and returns the item state.
5. The service writes the item, event and simulation state through the
   repository/unit-of-work layer.
6. The API returns the current item representation; queue position and
   `created_at` may not be available yet.

### Conveyor step

1. An operator calls `POST /api/v1/step` (or another control endpoint).
2. The service locks the simulator, executes one state transition and receives
   the processed item and new events.
3. Item status, sorting operation, event log and equipment/simulation state are
   committed in one unit of work.
4. A domain rejection is a normal sorting result (`assigned_zone = REJECT`),
   not an HTTP error.
5. If persistence fails, the in-memory snapshot is rolled back and the request
   fails rather than exposing state that was not stored.

### Read models

- `GET /api/v1/status` and `GET /api/v1/config` expose the current simulated
  state and configuration.
- `GET /api/v1/items` and `GET /api/v1/items/{item_id}` expose item state.
- `GET /api/v1/events` exposes the event history.
- `GET /api/v1/items/{item_id}/operations` and
  `GET /api/v1/sorting-operations` expose sorting results.

The PHP dashboard and the 1C demo consume these endpoints. They never issue SQL
against the warehouse database.

## 4. Persistence model

The schema is managed by Alembic. The current migration head at the time of
writing is `233ef04b2d64`.

| Table | Purpose |
|---|---|
| `warehouse_items` | One row per physical item, including status, requested/assigned zone and queue position |
| `sorting_operations` | Result of processing an item: sorting lane or `REJECT`, timestamp |
| `conveyor_events` | Chronological event log with monotonic sequence numbers |
| `equipment_status` | Current state of the simulated conveyor component |
| `simulation_state` | Singleton row with valid zones, maximum queue size and related configuration |
| `alembic_version` | Applied migration revision |

The in-memory simulator remains the owner of domain rules. SQLAlchemy models and
repositories are a persistence adapter; they do not contain sorting logic.

## 5. Concurrency and recovery

- A `threading.Lock` in `WarehouseService` serializes state-changing operations
  inside one API process.
- The API is designed for **one Uvicorn worker and one API replica**. The
  simulator state is process-local; running multiple workers would create
  independent in-memory states that overwrite each other's persisted snapshots.
- On startup, `WarehouseService.restore()` reads the persisted items,
  operations, equipment status and simulation state and rebuilds the queue and
  counters. If restore fails, the application does not silently continue with a
  partially restored state.
- Persistence writes and in-memory changes are paired. A failed database
  transaction restores the previous snapshot.
- Horizontal scaling would require a different ownership model (a single writer,
  a shared state store, or database-backed concurrency control) and is outside
  the current scope.

## 6. Deployment view

Docker Compose starts three services:

```text
postgres (healthy)
    |
    v
migrate (alembic upgrade head, exit code 0)
    |
    v
api (Uvicorn, one worker, healthy)
```

- `postgres` stores data in the named volume
  `warehouse-automation-simulator_warehouse_pgdata` by default. The volume name
  can be overridden with `WAREHOUSE_PGDATA_VOLUME`.
- `migrate` is a one-shot service. The API starts only after it exits with code
  0 (`service_completed_successfully`).
- `api` exposes FastAPI and Swagger UI. Its health check calls `/health`.
- PostgreSQL and API ports bind to `127.0.0.1` only. `POSTGRES_HOST_PORT` and
  `API_HOST_PORT` allow isolated local stacks to use different host ports.
- `COMPOSE_PROJECT_NAME` allows a second checkout to use a separate Compose
  project without replacing the primary containers.

The PHP dashboard is started on the host with `php -S 127.0.0.1:8080 -t public`
after `composer install`. The 1C demo runs in 1C:Enterprise and is configured
with the API base URL. Both are clients of the API, not Compose services.

## 7. Safety and security boundaries

- The project is a learning simulation. It is not a safety-certified control
  system and must not be connected to real equipment.
- All demonstration items, barcodes, suppliers and stock movements are
  synthetic.
- The PHP dashboard and 1C use HTTP/JSON only. Direct database access from
  either client is prohibited by the architecture and the integration contract.
- The default PostgreSQL password (`warehouse_dev`) is a local demonstration
  value, not a production secret. It must be replaced for any non-local use.
- The API has no authentication and no TLS. Publishing it beyond localhost is
  out of scope for this version.
- The API returns structured error codes; clients must not depend on the
  human-readable `detail` text.

## 8. Quality gates

- Python unit and API tests, including failure paths and state restoration.
- PostgreSQL integration tests against an isolated test database.
- PHP unit tests and PHP end-to-end tests against the running API.
- Docker image build and Compose configuration validation in CI.
- Ruff linting for the Python codebase.
- Five GitHub Actions jobs must pass before a release is tagged.

## 9. Related documents

- [Requirements (historical MVP baseline)](requirements.md)
- [Roadmap and current phase status](roadmap.md)
- [1C:Enterprise integration contract](integration-1c.md)
- [Project README](../README.md)
