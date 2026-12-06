# Architecture

## Current prototype

```text
CLI
 |
 v
WarehouseSimulator
 |-- Conveyor state machine
 |-- FIFO item queue
 |-- Barcode and configurable destination rules (default lanes A/B)
 |-- Event log
 |
 v
Domain objects (WarehouseItem, SimulationEvent, Conveyor)
```

The simulation engine is deterministic and independent of web frameworks or database libraries. This keeps the core rules easy to test and later reuse from an API, a web dashboard, or a 1C integration demonstration.

## Planned architecture

```text
Browser dashboard (planned)
        |
        v
FastAPI REST API (planned)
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
