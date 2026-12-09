# Warehouse Automation Simulator

[![CI](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/actions/workflows/tests.yml)
[![Secret scan](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/actions/workflows/secret-scan.yml/badge.svg?branch=main)](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/actions/workflows/secret-scan.yml)

[English](README.md) | [Русский](README.ru.md)

**Educational project by Anton Yudin**
Python · Warehouse processes · Conveyor logic · Sorting · Event logging

> A software-only simulator of a small warehouse conveyor and sorting line. It models item intake, barcode scanning, destination validation, sorting lanes, conveyor states, fault handling, and an event history.

**Important:** this is a learning simulation. It does not control real conveyors, motors, sensors, PLCs, or industrial equipment and is not a safety-certified control system.

## Why this project exists

The project demonstrates the intersection of software development and industrial automation:

- Python application and domain modelling;
- warehouse item flow and sorting rules;
- sensor-event simulation;
- state-machine design;
- fault handling and event logging;
- automated tests.

## Current status

The project currently includes the simulation core, a FastAPI HTTP API,
PostgreSQL persistence, a PHP operator dashboard and a 1C:Enterprise demo
integration.

Implemented:
- FIFO queue for incoming items;
- simple barcode validation (`SKU-...`);
- sorting to configurable lanes (A and B by default; additional lanes such as C can be enabled);
- reject lane for invalid barcodes or unknown destinations;
- conveyor states: `STOPPED`, `RUNNING`, `JAMMED`, `EMERGENCY_STOP`;
- queue overflow fault;
- emergency stop and fault reset;
- chronological event log;
- FastAPI HTTP API with Swagger UI;
- PostgreSQL persistence for simulations, items and events, including a sequence-ordered event journal with tick/sequence recovery after API restarts (SQLAlchemy + psycopg, Alembic migrations);
- PHP operator dashboard that consumes the HTTP API;
- 1C:Enterprise demo data exchange;
- structured JSON logging in the API and dashboard;
- Docker Compose packaging for the API and PostgreSQL, with migrations before API startup;
- GitHub Actions workflows with six jobs: unit, database integration, PHP, PHP end-to-end, Docker build and Gitleaks secret scan;
- automated tests for the simulator, API, persistence and dashboard.

## Release status

- [`v0.2.1`](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/releases/tag/v0.2.1) — current published release, including persistent event history, restart recovery for `tick` and `sequence`, and barcode rejection during simulator processing.
- [`v0.2.0`](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/releases/tag/v0.2.0) — first public portfolio release and source of the original demo materials.

MQTT-based simulated sensor messages remain a future extension and are not part
of the current release.

## Demo

[Watch the 2:25 project demonstration (MP4)](https://github.com/antojjbhhv-crypto/warehouse-automation-simulator/releases/download/v0.2.0/warehouse-automation-week7-stage7.2-demo-r4.mp4)

### Screenshots

> The screenshots show the current operator interface. The UI was not changed between `v0.2.0` and `v0.2.1`; the latter focuses on persistence reliability and barcode handling. Version labels visible in some screenshots reflect the application version at the time of capture.

![Desktop dashboard](docs/screenshots/dashboard-desktop.png)

![Inventory](docs/screenshots/inventory-desktop.png)

![Swagger API](docs/screenshots/api-swagger.png)

![Simulator events](docs/screenshots/simulator-events.png)

![Docker Compose](docs/screenshots/docker-compose-status.png)

Additional views:
- [Mobile dashboard](docs/screenshots/dashboard-mobile.png)
- [Full mobile dashboard](docs/screenshots/dashboard-mobile-full.png)

## Documentation

- [Architecture](docs/architecture.md)
- [1C:Enterprise integration contract](docs/integration-1c.md)
- [Roadmap and release status](docs/roadmap.md)
- [Historical MVP requirements](docs/requirements.md)

## Requirements

- Python 3.11 or newer
- Git
- Docker Desktop or Docker Engine with Compose v2 (for the containerized run)

## Run locally

### Windows PowerShell

```powershell
py -3.11 -m venv .venv
.\.venv\Scripts\Activate.ps1
python -m pip install --upgrade pip
python -m pip install -e ".[dev]"
python -m warehouse_automation
```

### Linux / macOS

```bash
python3.11 -m venv .venv
source .venv/bin/activate
python -m pip install --upgrade pip
python -m pip install -e ".[dev]"
python -m warehouse_automation
```

## Run with Docker Compose

Start the API and PostgreSQL together:

```bash
docker compose up -d --build --wait
```

Compose starts three services:

- `postgres` — PostgreSQL 17, data stored in the
  `warehouse-automation-simulator_warehouse_pgdata` volume;
- `migrate` — one-shot `alembic upgrade head`; it must exit with code 0;
- `api` — FastAPI with one Uvicorn worker, started only after migrations complete.

The API is available at <http://127.0.0.1:8000>, with Swagger UI at `/docs`.
PostgreSQL and API ports are published on `127.0.0.1` only.

```bash
docker compose ps
docker compose logs -f api
docker compose down          # keeps the PostgreSQL volume
docker compose up -d --wait  # restores the data and applies migrations
```

Do not run `docker compose down -v`: it deletes the PostgreSQL volume and the
warehouse data. The PHP dashboard keeps using the API over HTTP and does not
connect to PostgreSQL directly.

The defaults keep the existing volume name and ports. For a second copy, isolate
the Compose project, volume and published ports:

```bash
COMPOSE_PROJECT_NAME=warehouse-automation-simulator-clone \
WAREHOUSE_PGDATA_VOLUME=warehouse-automation-simulator-clone_pgdata \
POSTGRES_HOST_PORT=55432 \
API_HOST_PORT=18000 \
docker compose up -d --build --wait
```

```powershell
$env:COMPOSE_PROJECT_NAME = "warehouse-automation-simulator-clone"
$env:WAREHOUSE_PGDATA_VOLUME = "warehouse-automation-simulator-clone_pgdata"
$env:POSTGRES_HOST_PORT = "55432"
$env:API_HOST_PORT = "18000"
docker compose up -d --build --wait
```

`COMPOSE_PROJECT_NAME` isolates container names and the network;
`WAREHOUSE_PGDATA_VOLUME` isolates database data. The default volume remains
`warehouse-automation-simulator_warehouse_pgdata`, and the default ports remain
5432 and 8000.

If PostgreSQL is already using port 5432 on the host, stop it or change
`POSTGRES_HOST_PORT`. If you override `POSTGRES_PASSWORD`, use a URL-safe value
or adjust `DATABASE_URL`; reserved characters such as `@` must be percent-encoded.
`.env.example` documents the host-side database URLs; `web-dashboard/.env.example`
documents the dashboard API settings.

Validate the Docker setup without starting it:

```bash
docker compose config --quiet
docker build --tag warehouse-automation-api:ci .
```

## Run tests

Install the test and database extras:

```bash
python -m pip install -e ".[dev,db]"
```

Unit tests do not need a running PostgreSQL:

```bash
pytest -m "not integration"
```

By default `pytest` runs both unit and integration tests. The full suite
requires a dedicated PostgreSQL database whose name ends with `_test`:

```bash
pytest -q
```

### Prepare the test database (Linux / macOS)

```bash
docker compose up -d postgres --wait

docker compose exec postgres psql -U warehouse -d postgres -tAc \
  "SELECT 1 FROM pg_database WHERE datname='warehouse_test'" | grep -q 1 \
  || docker compose exec postgres createdb -U warehouse warehouse_test

export DATABASE_URL=postgresql+psycopg://warehouse:warehouse_dev@127.0.0.1:5432/warehouse_test
export WAREHOUSE_TEST_DATABASE_URL="$DATABASE_URL"
alembic upgrade head
```

### Prepare the test database (Windows PowerShell)

```powershell
docker compose up -d postgres --wait

docker compose exec postgres psql -U warehouse -d postgres -tAc "SELECT 1 FROM pg_database WHERE datname='warehouse_test'"
# If the query returns no row:
docker compose exec postgres createdb -U warehouse warehouse_test

$env:DATABASE_URL = "postgresql+psycopg://warehouse:warehouse_dev@127.0.0.1:5432/warehouse_test"
$env:WAREHOUSE_TEST_DATABASE_URL = $env:DATABASE_URL
.\.venv\Scripts\python.exe -m alembic upgrade head
```

`DATABASE_URL` and `WAREHOUSE_TEST_DATABASE_URL` must point to the same test
database, and its name must end with `_test`. Otherwise integration tests fail
instead of being skipped.

```bash
pytest -m integration        # PostgreSQL integration tests
pytest -m "not integration"  # unit tests only, no database required
```

### PHP dashboard integration tests

Start FastAPI against the test database and keep its JSON log file:

```powershell
$env:DATABASE_URL = "postgresql+psycopg://warehouse:warehouse_dev@127.0.0.1:5432/warehouse_test"
$env:WAREHOUSE_TEST_DATABASE_URL = $env:DATABASE_URL
.\.venv\Scripts\python.exe -m uvicorn warehouse_automation.api.main:app --port 8000 *> api-test.log
```

In a second terminal:

```powershell
$env:WAREHOUSE_API_BASE_URL = "http://127.0.0.1:8000"
$env:WAREHOUSE_API_LOG_FILE = (Resolve-Path api-test.log)
cd web-dashboard
php vendor/bin/phpunit --testsuite integration
```

Linux / macOS:

```bash
export DATABASE_URL=postgresql+psycopg://warehouse:warehouse_dev@127.0.0.1:5432/warehouse_test
export WAREHOUSE_TEST_DATABASE_URL="$DATABASE_URL"
.venv/bin/python -m uvicorn warehouse_automation.api.main:app --port 8000 > api-test.log 2>&1
```

```bash
export WAREHOUSE_API_BASE_URL=http://127.0.0.1:8000
export WAREHOUSE_API_LOG_FILE="$PWD/api-test.log"
cd web-dashboard
php vendor/bin/phpunit --testsuite integration
```

The live suite verifies `X-Request-ID` correlation between PHP and FastAPI,
covers an unreachable API and restores the conveyor to `stopped` even when a
test fails.

## Run the API

```powershell
.\.venv\Scripts\Activate.ps1
uvicorn warehouse_automation.api.main:app --reload
```

Open <http://127.0.0.1:8000/docs> for the interactive Swagger UI. The API is
configured with lanes A, B and C by default; the simulator core itself still
defaults to A and B.

### Endpoints

| Method | Endpoint | Purpose |
|---|---|---|
| GET | `/health` | Liveness check |
| GET | `/api/v1/config` | Configured zones, queue size and barcode prefix |
| GET | `/api/v1/status` | Conveyor state, tick and queue snapshot |
| POST | `/api/v1/items` | Add one item to the FIFO queue |
| POST | `/api/v1/step` | Process at most one item |
| POST | `/api/v1/emergency-stop` | Activate emergency stop |
| GET | `/api/v1/events` | Read the event journal |
| POST | `/api/v1/start` | Start the conveyor (additional control endpoint) |
| POST | `/api/v1/stop` | Stop the conveyor normally |
| POST | `/api/v1/reset-fault` | Reset a jam or emergency stop |

The additional `start`, `stop` and `reset-fault` endpoints expose the existing
state machine; they do not contain separate business logic.

```powershell
$body = @{ item_id = "ITEM-001"; barcode = "SKU-123456"; destination_zone = "A" } | ConvertTo-Json
Invoke-RestMethod -Method Post -Uri http://127.0.0.1:8000/api/v1/items -ContentType "application/json" -Body $body
Invoke-RestMethod -Method Post -Uri http://127.0.0.1:8000/api/v1/start
Invoke-RestMethod -Method Post -Uri http://127.0.0.1:8000/api/v1/step
```

## Run the PHP dashboard

Start the API first, then install the dashboard dependencies and serve
`web-dashboard/public`:

```powershell
cd web-dashboard
composer install
$env:WAREHOUSE_API_BASE_URL = "http://127.0.0.1:8000"
php -S 127.0.0.1:8080 -t public
```

Linux / macOS:

```bash
cd web-dashboard
composer install
export WAREHOUSE_API_BASE_URL=http://127.0.0.1:8000
php -S 127.0.0.1:8080 -t public
```

Open <http://127.0.0.1:8080>. The dashboard uses the API over HTTP and does not
connect to PostgreSQL. `web-dashboard/.env.example` lists the API base URL and
timeout settings.

## 1C:Enterprise demo integration

The 1C part is a demonstration HTTP/JSON exchange. It does not control real
equipment and does not access PostgreSQL directly. The full contract, including
identifiers, polling, retries, error handling and acceptance scenarios, is in
[`docs/integration-1c.md`](docs/integration-1c.md). The API base URL is
configured in 1C; the default is `http://127.0.0.1:8000`.

## Example behavior

The demo adds four items to the conveyor:

- a valid item for lane A;
- a valid item for lane B;
- an item with an invalid barcode;
- an item with an unsupported destination.

The first two are sorted. The last two are sent to the reject lane. Each important action is written to the event log.

## Configurable sorting lanes

By default the simulator accepts lanes A and B. Pass `valid_zones` to replace
the default set:

```python
simulator = WarehouseSimulator(valid_zones={"A", "B", "C"})
```

An item for lane C is then sorted to C, while an item for an unknown lane still
goes to `REJECT`. `valid_zones` must contain at least one non-empty string; an
empty set, a non-string value, or a bare string raises an error at construction
time.

## Repository structure

```text
warehouse-automation-simulator/
├── .dockerignore
├── .github/
│   └── workflows/
├── Dockerfile
├── alembic/
│   └── versions/
├── docs/
│   ├── architecture.md
│   ├── integration-1c.md
│   ├── requirements.md
│   └── roadmap.md
├── src/
│   └── warehouse_automation/
│       ├── api/
│       ├── domain/
│       ├── logging/
│       ├── persistence/
│       ├── services/
│       └── simulator/
├── tests/
├── web-dashboard/
│   ├── app/
│   ├── public/
│   └── tests/
├── alembic.ini
├── docker-compose.yml
├── pyproject.toml
└── README.md
```

## Acceptance criteria

- [x] Valid barcode + known destination sorts to the correct lane.
- [x] Invalid barcode goes to `REJECT`.
- [x] Unknown destination goes to `REJECT`.
- [x] Default lanes remain A and B; `valid_zones` can add lane C or replace the set.
- [x] Unknown destinations are still rejected when custom lanes are configured.
- [x] Invalid `valid_zones` configuration fails at construction time.
- [x] Duplicate item IDs are rejected.
- [x] Queue overflow moves the conveyor to `JAMMED`.
- [x] Emergency stop can be reset to `STOPPED`.
- [x] Processing is blocked unless the conveyor is `RUNNING`.
- [x] FIFO order is preserved.
- [x] Events have monotonically increasing sequence numbers.
- [x] HTTP API starts and serves Swagger UI at `/docs`.
- [x] API exposes config, status, items, step, emergency stop and events.
- [x] API returns 422 for invalid payloads and 409/404 for conflicts.
- [x] PostgreSQL persistence for simulations, items and events.
- [x] PHP operator dashboard backed by the HTTP API.
- [x] 1C:Enterprise demo data exchange.
- [x] Docker Compose packaging for the API and PostgreSQL.
- [x] Automatic Alembic migrations before API startup.
- [x] Gitleaks secret scan in GitHub Actions.
- [x] Final demo materials.

## License

**License:** MIT — see [LICENSE](LICENSE).

## Author

Anton Yudin — aspiring IT and industrial automation specialist.

GitHub: https://github.com/antojjbhhv-crypto
