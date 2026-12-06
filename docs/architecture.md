# Architecture

## Current architecture (v0.2.0)

```text
CLI                      HTTP clients / Swagger UI
 |                              |
 v                              v
WarehouseSimulator <---- FastAPI application
 |                         |-- routes.py
 |                         |-- schemas.py
 |                         |-- main.py (app factory + error mapping)
 |
 |-- Conveyor state machine
 |-- FIFO item queue
 |-- Barcode and configurable destination rules (default lanes A/B)
 |-- Event log
 |
 v
Domain objects (WarehouseItem, SimulationEvent, Conveyor)
```

The simulation engine is deterministic and independent of web frameworks or database libraries. The API is a thin adapter: it validates HTTP payloads, takes a process-local lock, calls the same `WarehouseSimulator` methods, and serializes the result. The API starts with lanes A, B and C; the engine default remains A/B.

## Planned architecture

```text
Browser dashboard (planned)
        |
        v
FastAPI API (implemented in v0.2.0)
        |
        +------ WarehouseSimulator (Python domain logic)
        |
        +------ PostgreSQL repository (planned)
        |
        +------ Event history / reporting (planned)

Optional later integrations:
- PHP web portal consuming the REST API
- 1C:Enterprise demonstration exchange using documented JSON/HTTP messages
- MQTT message broker for simulated sensor telemetry
```

## Important safety boundary

This project is a learning simulator only. It must not be presented as a validated industrial control system and must not be connected to real equipment. Any future PLC example remains a separate educational simulation unless designed, reviewed, and commissioned by qualified professionals.
