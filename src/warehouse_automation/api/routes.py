"""HTTP routes for the warehouse simulator.

All route handlers are synchronous, so FastAPI runs them in a thread pool.
Concurrency is owned by ``WarehouseService`` and its application-level lock.
"""

from __future__ import annotations

import logging
from typing import Annotated, Literal

from fastapi import APIRouter, Depends, HTTPException, Path, Query, Request, status
from fastapi.exceptions import RequestValidationError
from pydantic import AwareDatetime

from warehouse_automation import __version__
from warehouse_automation.api.schemas import (
    ConfigResponse,
    EmergencyStopRequest,
    ErrorResponse,
    EventResponse,
    HealthResponse,
    ItemCreate,
    ItemPage,
    ItemResponse,
    SortingOperationPage,
    SortingOperationResponse,
    StatusResponse,
    StepResponse,
)
from warehouse_automation.domain.barcode import BARCODE_PREFIX
from warehouse_automation.domain.enums import ItemState
from warehouse_automation.domain.models import WarehouseItem
from warehouse_automation.logging.json_logging import log_event
from warehouse_automation.services import ItemQuery, OperationQuery, WarehouseService

router = APIRouter()

_logger = logging.getLogger("warehouse_automation.api")


class InvalidHistoryRangeError(ValueError):
    """Raised when processed_from is not earlier than processed_to."""

ERROR_RESPONSES: dict[int, dict[str, object]] = {
    400: {"model": ErrorResponse, "description": "Invalid request"},
    404: {"model": ErrorResponse, "description": "Nothing to process"},
    409: {"model": ErrorResponse, "description": "Conflict with current simulator state"},
    422: {"model": ErrorResponse, "description": "Request validation failed"},
}

VALIDATION_ERROR_RESPONSE: dict[int, dict[str, object]] = {
    422: ERROR_RESPONSES[422],
}

ITEM_OPERATIONS_RESPONSES: dict[int, dict[str, object]] = {
    404: ERROR_RESPONSES[404],
    422: ERROR_RESPONSES[422],
}

ITEM_GET_RESPONSES: dict[int, dict[str, object]] = {
    404: {"model": ErrorResponse, "description": "Warehouse item not found"},
    422: ERROR_RESPONSES[422],
}


def get_service(request: Request) -> WarehouseService:
    """Return the application service that owns simulator state."""
    return request.app.state.warehouse_service


ServiceDep = Annotated[WarehouseService, Depends(get_service)]


def _status(service: WarehouseService) -> StatusResponse:
    snapshot = service.get_status()
    return StatusResponse(
        conveyor_state=snapshot.conveyor_state,
        tick=snapshot.tick,
        queue_size=len(snapshot.pending_item_ids),
        pending_item_ids=list(snapshot.pending_item_ids),
        processed_items=snapshot.processed_items,
    )


def _optional_text(value: str | None) -> str | None:
    if value is None:
        return None
    value = value.strip()
    return value or None


def _item_response(item: WarehouseItem) -> ItemResponse:
    return ItemResponse(
        item_id=item.item_id,
        barcode=item.barcode,
        requested_zone=item.destination_zone,
        status=item.state,
        assigned_zone=item.assigned_zone,
    )


def _log_conveyor_state(request: Request, service: WarehouseService) -> None:
    log_event(
        _logger,
        logging.INFO,
        "conveyor_state",
        request_id=getattr(request.state, "request_id", None),
        method=request.method,
        path=request.url.path,
        status=status.HTTP_200_OK,
        state=service.get_status().conveyor_state.value,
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
def get_config(service: ServiceDep) -> ConfigResponse:
    """Expose the configured sorting lanes and queue capacity."""
    config = service.get_config()
    return ConfigResponse(
        valid_zones=list(config.valid_zones),
        max_queue_size=config.max_queue_size,
        barcode_prefix=BARCODE_PREFIX,
    )


@router.get("/api/v1/status", response_model=StatusResponse, tags=["warehouse"])
def get_status(service: ServiceDep) -> StatusResponse:
    """Return the current conveyor state and queue snapshot."""
    return _status(service)


@router.get(
    "/api/v1/items",
    response_model=ItemPage,
    responses=VALIDATION_ERROR_RESPONSE,
    tags=["warehouse"],
)
def list_items(
    service: ServiceDep,
    q: Annotated[str | None, Query(max_length=128)] = None,
    status: Annotated[ItemState | None, Query()] = None,
    requested_zone: Annotated[str | None, Query(max_length=32)] = None,
    assigned_zone: Annotated[str | None, Query(max_length=32)] = None,
    limit: Annotated[int, Query(ge=1, le=200)] = 50,
    offset: Annotated[int, Query(ge=0)] = 0,
) -> ItemPage:
    """Return one filtered page of persisted warehouse items."""
    query = ItemQuery(
        q=q.strip() if q is not None and q.strip() else None,
        status=status,
        requested_zone=(
            requested_zone.strip()
            if requested_zone is not None and requested_zone.strip()
            else None
        ),
        assigned_zone=(
            assigned_zone.strip()
            if assigned_zone is not None and assigned_zone.strip()
            else None
        ),
        limit=limit,
        offset=offset,
    )
    page = service.list_items(query)
    return ItemPage(
        items=[ItemResponse.model_validate(item) for item in page.items],
        total=page.total,
        limit=page.limit,
        offset=page.offset,
    )


@router.get(
    "/api/v1/items/",
    response_model=ItemResponse,
    include_in_schema=False,
)
def get_item_without_id() -> ItemResponse:
    """Reject a single-item request with an empty path identifier."""
    raise RequestValidationError(
        [
            {
                "type": "string_too_short",
                "loc": ("path", "item_id"),
                "msg": "String should have at least 1 character",
                "input": "",
            }
        ]
    )


@router.get(
    "/api/v1/items/{item_id}",
    response_model=ItemResponse,
    responses=ITEM_GET_RESPONSES,
    tags=["warehouse"],
)
def get_item(
    service: ServiceDep,
    item_id: Annotated[str, Path(min_length=1, max_length=64)],
) -> ItemResponse:
    """Return one persisted warehouse item by ID."""
    item = service.get_item(item_id)
    return ItemResponse.model_validate(item)


@router.get(
    "/api/v1/sorting-operations",
    response_model=SortingOperationPage,
    responses=VALIDATION_ERROR_RESPONSE,
    tags=["warehouse"],
)
def list_sorting_operations(
    service: ServiceDep,
    limit: Annotated[int, Query(ge=1, le=200)] = 50,
    offset: Annotated[int, Query(ge=0)] = 0,
    item_id: Annotated[str | None, Query(max_length=64)] = None,
    barcode: Annotated[str | None, Query(max_length=128)] = None,
    result: Annotated[Literal["sorted", "rejected"] | None, Query()] = None,
    requested_zone: Annotated[str | None, Query(max_length=32)] = None,
    assigned_zone: Annotated[str | None, Query(max_length=32)] = None,
    processed_from: Annotated[AwareDatetime | None, Query()] = None,
    processed_to: Annotated[AwareDatetime | None, Query()] = None,
) -> SortingOperationPage:
    """Return one filtered page of persisted sorting operations."""
    if (
        processed_from is not None
        and processed_to is not None
        and processed_from >= processed_to
    ):
        raise InvalidHistoryRangeError(
            "processed_from must be earlier than processed_to"
        )

    query = OperationQuery(
        item_id=_optional_text(item_id),
        barcode=_optional_text(barcode),
        result=result,
        requested_zone=_optional_text(requested_zone),
        assigned_zone=_optional_text(assigned_zone),
        processed_from=processed_from,
        processed_to=processed_to,
        limit=limit,
        offset=offset,
    )
    page = service.list_sorting_operations(query)
    return SortingOperationPage(
        operations=[
            SortingOperationResponse.model_validate(operation)
            for operation in page.operations
        ],
        total=page.total,
        limit=page.limit,
        offset=page.offset,
    )


@router.get(
    "/api/v1/items/{item_id}/operations",
    response_model=list[SortingOperationResponse],
    responses=ITEM_OPERATIONS_RESPONSES,
    tags=["warehouse"],
)
def list_item_operations(
    service: ServiceDep,
    item_id: Annotated[str, Path(min_length=1, max_length=64)],
) -> list[SortingOperationResponse]:
    """Return all persisted operations for one item, oldest first."""
    operations = service.list_item_operations(item_id)
    return [
        SortingOperationResponse.model_validate(operation)
        for operation in operations
    ]


@router.post(
    "/api/v1/items",
    response_model=ItemResponse,
    status_code=status.HTTP_201_CREATED,
    responses=ERROR_RESPONSES,
    tags=["warehouse"],
)
def add_item(payload: ItemCreate, service: ServiceDep, request: Request) -> ItemResponse:
    """Place one new item into the FIFO queue."""
    item = WarehouseItem(
        item_id=payload.item_id,
        barcode=payload.barcode,
        destination_zone=payload.destination_zone,
    )
    service.add_item(item)
    log_event(
        _logger,
        logging.INFO,
        "item_created",
        request_id=getattr(request.state, "request_id", None),
        method=request.method,
        path=request.url.path,
        status=status.HTTP_201_CREATED,
        item_id=item.item_id,
    )
    return _item_response(item)


@router.post(
    "/api/v1/start",
    response_model=StatusResponse,
    responses=ERROR_RESPONSES,
    tags=["control"],
)
def start_conveyor(service: ServiceDep, request: Request) -> StatusResponse:
    """Start the conveyor."""
    service.start()
    _log_conveyor_state(request, service)
    return _status(service)


@router.post(
    "/api/v1/stop",
    response_model=StatusResponse,
    responses=ERROR_RESPONSES,
    tags=["control"],
)
def stop_conveyor(service: ServiceDep, request: Request) -> StatusResponse:
    """Stop the conveyor normally."""
    service.stop()
    _log_conveyor_state(request, service)
    return _status(service)


@router.post(
    "/api/v1/reset-fault",
    response_model=StatusResponse,
    responses=ERROR_RESPONSES,
    tags=["control"],
)
def reset_fault(service: ServiceDep, request: Request) -> StatusResponse:
    """Reset a jam or emergency stop back to the stopped state."""
    service.reset_fault()
    _log_conveyor_state(request, service)
    return _status(service)


@router.post(
    "/api/v1/step",
    response_model=StepResponse,
    responses=ERROR_RESPONSES,
    tags=["warehouse"],
)
def step(service: ServiceDep, request: Request) -> StepResponse:
    """Process at most one queued item."""
    processed = service.step()
    if processed is None:
        raise HTTPException(status_code=404, detail="No items in queue")
    event = (
        "item_sorted" if processed.state == ItemState.SORTED else "item_rejected"
    )
    log_event(
        _logger,
        logging.INFO,
        event,
        request_id=getattr(request.state, "request_id", None),
        method=request.method,
        path=request.url.path,
        status=status.HTTP_200_OK,
        item_id=processed.item_id,
        assigned_zone=processed.assigned_zone,
        state=processed.state.value,
    )
    return StepResponse(
        processed_item=_item_response(processed),
        status=_status(service),
    )


@router.post(
    "/api/v1/emergency-stop",
    response_model=StatusResponse,
    responses=ERROR_RESPONSES,
    tags=["control"],
)
def emergency_stop(
    service: ServiceDep,
    request: Request,
    payload: EmergencyStopRequest | None = None,
) -> StatusResponse:
    """Activate the emergency stop and record an optional reason."""
    reason = payload.reason if payload is not None else "Emergency stop activated"
    service.emergency_stop(reason=reason)
    # The user-provided reason is NOT logged (contract: no arbitrary user text).
    _log_conveyor_state(request, service)
    return _status(service)


@router.get(
    "/api/v1/events",
    response_model=list[EventResponse],
    responses=VALIDATION_ERROR_RESPONSE,
    tags=["warehouse"],
)
def list_events(
    service: ServiceDep,
    limit: Annotated[int, Query(ge=1, le=1000)] = 100,
    since_sequence: Annotated[int, Query(ge=0)] = 0,
) -> list[EventResponse]:
    """Return the latest events, optionally after a known sequence number."""
    events = [
        event for event in service.get_events() if event.sequence > since_sequence
    ]
    return [EventResponse.model_validate(event) for event in events[-limit:]]