# Functional requirements — MVP (historical baseline)

> **Note:** this document is a historical baseline. It records the original
> MVP requirements and is kept for traceability; it is not the current
> specification. Beyond this baseline the implemented project also ships
> PostgreSQL persistence, a PHP operator dashboard and a 1C:Enterprise demo
> integration; the dashboard and 1C use the HTTP API. It also includes Docker
> Compose packaging, structured logging and CI. For the current architecture see
> [`architecture.md`](architecture.md) and [`roadmap.md`](roadmap.md).

## Goal

Build a software-only educational model of a small automated warehouse line. The first release demonstrates that the author understands item flow, sensor events, sorting rules, conveyor states, fault handling, and event logging.

## Actors

- Operator: starts/stops the simulated conveyor and resets simulated faults.
- Warehouse system: receives items, scans barcodes, validates destinations, sorts items, and records events.

## Functional scope

1. Accept an item with a unique ID, barcode, and destination zone.
2. Keep items in a FIFO queue.
3. Enforce a configurable maximum queue size.
4. Simulate a photoelectric sensor at the scanning point.
5. Validate a simple barcode format (`SKU-...`).
6. Route valid items to a configurable set of sorting lanes. A and B are the
   default; additional lanes such as C can be enabled by configuration.
7. Route items with invalid barcodes or destinations outside the configured
   set to REJECT.
8. Record a chronological event log with sequence number and simulation tick.
9. Model STOPPED, RUNNING, JAMMED, and EMERGENCY_STOP states.
10. Require a fault reset before the conveyor can restart after JAMMED or EMERGENCY_STOP.
11. Reject an invalid zone configuration (empty set, non-string entry, or a
    bare string instead of a collection) at construction time.

## API scope (v0.2.0)

1. Expose `GET /health` for liveness.
2. Expose `GET /api/v1/config`, `GET /api/v1/status`, `GET /api/v1/events`.
3. Expose `POST /api/v1/items`, `POST /api/v1/step`, `POST /api/v1/emergency-stop`.
4. Expose `POST /api/v1/start`, `POST /api/v1/stop`, `POST /api/v1/reset-fault`
   as additional control endpoints for the existing state machine.
5. Return `422` for invalid payloads, `409` for duplicate items, queue
   overflow, or invalid state transitions, and `404` when a step has no item.
6. Serve interactive Swagger UI at `/docs`.
7. Reuse `WarehouseSimulator`; the API must not duplicate sorting, queue, or
   state-transition logic.

## Non-functional scope

- Python 3.11+.
- Deterministic behavior so tests can reproduce results.
- Clear separation between domain logic and future API/database layers.
- Automated tests for normal and failure paths.
- No real hardware, PLC, motor, or network connection.

## Out of scope for the first MVP

- Real PLC control or industrial protocols.
- Real-time motor physics or conveyor speed calculations.
- User authentication and multi-tenant access.
- Production safety certification.
