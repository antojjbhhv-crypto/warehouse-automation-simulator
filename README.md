# Warehouse Automation Simulator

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

`v0.2.0` — simulation core plus a FastAPI HTTP API.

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
- automated tests for the simulator and the API.

Planned:
- PostgreSQL persistence;
- browser dashboard;
- PHP client portal;
- 1C:Enterprise demo data exchange;
- MQTT-based simulated sensor messages.

## Requirements

- Python 3.11 or newer
- Git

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

## Run tests

```bash
pytest -q
```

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
├── docs/
│   ├── architecture.md
│   ├── requirements.md
│   └── roadmap.md
├── src/
│   └── warehouse_automation/
│       ├── api/
│       │   ├── main.py
│       │   ├── routes.py
│       │   └── schemas.py
│       ├── domain/
│       │   ├── enums.py
│       │   └── models.py
│       ├── simulator/
│       │   └── engine.py
│       ├── cli.py
│       └── __main__.py
├── tests/
│   ├── test_api.py
│   └── test_simulator.py
├── .gitignore
├── LICENSE
└── pyproject.toml
```

## Acceptance criteria for v0.2.0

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
- [ ] PostgreSQL, dashboard, PHP and 1C integrations (planned, not yet implemented).

## Author

Anton Yudin — aspiring IT and industrial automation specialist.

GitHub: https://github.com/antojjbhhv-crypto
