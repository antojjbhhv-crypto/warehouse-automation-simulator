"""HTTP routes for the warehouse simulator.

All route handlers are synchronous, so FastAPI runs them in a thread pool.
The application-level ``threading.Lock`` is therefore the correct primitive
for protecting the shared in-memory simulator.
"""

from __future__ import annotations

from typing import Annotated

from fastapi import APIRouter, Depends, HTTPException, Query, Request, status

from warehouse_automation import __version__
from warehouse_automation.api.schemas import (
    ConfigResponse,
    EmergencyStopRequest,
    ErrorResponse,
    EventResponse,
    HealthResponse,
    ItemCreate,
    ItemResponse,
    StatusResponse,
    StepResponse,
)
from warehouse_automation.domain.models import WarehouseItem
from warehouse_automation.simulator.engine import WarehouseSimulator

router = APIRouter()

ERROR_RESPONSES: dict[int, dict[str, object]] = {
    400: {"model": ErrorResponse, "description": "Invalid request"},
    404: {"model": ErrorResponse, "description": "Nothing to process"},
    409: {"model": ErrorResponse, "description": "Conflict with current simulator state"},
    422: {"model": ErrorResponse, "description": "Request validation failed"},
}


def get_simulator(request: Request) -> WarehouseSimulator:
    """Return the simulator instance owned by the application."""
    return request.app.state.simulator


SimulatorDep = Annotated[WarehouseSimulator, Depends(get_simulator)]


def _status(simulator: WarehouseSimulator) -> StatusResponse:
    pending = simulator.pending_item_ids
    return StatusResponse(
        conveyor_state=simulator.conveyor.state,
        tick=simulator.tick,
        queue_size=len(pending),
        pending_item_ids=list(pending),
        processed_items=simulator.conveyor.processed_items,
    )


@router.get("/health", response_model=HealthResponse, tags=["system"])
def health() -> HealthResponse:
    """Return a simple liveness response."""
    return HealthResponse(
        status="ok",
        service="warehouse-automation-simulator",
        version=__version__,
    )


@router.get("/api/v1/config", response_model=ConfigResponse, tags=["warehouse"])
def get_config(request: Request, simulator: SimulatorDep) -> ConfigResponse:
    """Expose the configured sorting lanes and queue capacity."""
    with request.app.state.simulator_lock:
        return ConfigResponse(
            valid_zones=sorted(simulator.valid_zones),
            max_queue_size=simulator.conveyor.max_queue_size,
            barcode_prefix="SKU-",
        )


@router.get("/api/v1/status", response_model=StatusResponse, tags=["warehouse"])
def get_status(request: Request, simulator: SimulatorDep) -> StatusResponse:
    """Return the current conveyor state and queue snapshot."""
    with request.app.state.simulator_lock:
        return _status(simulator)


@router.post(
    "/api/v1/items",
    response_model=ItemResponse,
    status_code=status.HTTP_201_CREATED,
    responses=ERROR_RESPONSES,
    tags=["warehouse"],
)
def add_item(
    payload: ItemCreate,
    request: Request,
    simulator: SimulatorDep,
) -> ItemResponse:
    """Place one new item into the FIFO queue."""
    item = WarehouseItem(
        item_id=payload.item_id,
        barcode=payload.barcode,
        destination_zone=payload.destination_zone,
    )
    with request.app.state.simulator_lock:
        simulator.add_item(item)
        return ItemResponse.model_validate(item)


@router.post(
    "/api/v1/start",
    response_model=StatusResponse,
    responses=ERROR_RESPONSES,
    tags=["control"],
)
def start_conveyor(request: Request, simulator: SimulatorDep) -> StatusResponse:
    """Start the conveyor. This is an additional control endpoint."""
    with request.app.state.simulator_lock:
        simulator.start()
        return _status(simulator)


@router.post(
    "/api/v1/stop",
    response_model=StatusResponse,
    responses=ERROR_RESPONSES,
    tags=["control"],
)
def stop_conveyor(request: Request, simulator: SimulatorDep) -> StatusResponse:
    """Stop the conveyor normally."""
    with request.app.state.simulator_lock:
        simulator.stop()
        return _status(simulator)


@router.post(
    "/api/v1/reset-fault",
    response_model=StatusResponse,
    responses=ERROR_RESPONSES,
    tags=["control"],
)
def reset_fault(request: Request, simulator: SimulatorDep) -> StatusResponse:
    """Reset a jam or emergency stop back to the stopped state."""
    with request.app.state.simulator_lock:
        simulator.reset_fault()
        return _status(simulator)


@router.post(
    "/api/v1/step",
    response_model=StepResponse,
    responses=ERROR_RESPONSES,
    tags=["warehouse"],
)
def step(request: Request, simulator: SimulatorDep) -> StepResponse:
    """Process at most one queued item."""
    with request.app.state.simulator_lock:
        processed = simulator.step()
        if processed is None:
            raise HTTPException(status_code=404, detail="No items in queue")
        return StepResponse(
            processed_item=ItemResponse.model_validate(processed),
            status=_status(simulator),
        )


@router.post(
    "/api/v1/emergency-stop",
    response_model=StatusResponse,
    responses=ERROR_RESPONSES,
    tags=["control"],
)
def emergency_stop(
    request: Request,
    simulator: SimulatorDep,
    payload: EmergencyStopRequest | None = None,
) -> StatusResponse:
    """Activate the emergency stop and record an optional reason."""
    reason = payload.reason if payload is not None else "Emergency stop activated"
    with request.app.state.simulator_lock:
        simulator.emergency_stop(reason=reason)
        return _status(simulator)


@router.get(
    "/api/v1/events",
    response_model=list[EventResponse],
    tags=["warehouse"],
)
def list_events(
    request: Request,
    simulator: SimulatorDep,
    limit: Annotated[int, Query(ge=1, le=1000)] = 100,
    since_sequence: Annotated[int, Query(ge=0)] = 0,
) -> list[EventResponse]:
    """Return the latest events, optionally after a known sequence number."""
    with request.app.state.simulator_lock:
        events = [
            event for event in simulator.events if event.sequence > since_sequence
        ]
        return [EventResponse.model_validate(event) for event in events[-limit:]]
