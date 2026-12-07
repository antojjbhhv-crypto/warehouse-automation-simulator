"""FastAPI application factory for the warehouse simulator."""

from __future__ import annotations

from collections.abc import AsyncIterator
from contextlib import asynccontextmanager

from fastapi import FastAPI, Request
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse

from warehouse_automation import __version__
from warehouse_automation.api.routes import InvalidHistoryRangeError, router
from warehouse_automation.domain.models import (
    DuplicateItemError,
    InvalidStateTransition,
    ItemNotFoundError,
    QueueCapacityExceeded,
)
from warehouse_automation.services import WarehouseService
from warehouse_automation.simulator.engine import WarehouseSimulator

DEFAULT_API_VALID_ZONES = frozenset({"A", "B", "C"})
DEFAULT_API_MAX_QUEUE_SIZE = 5


def _error_response(
    status_code: int,
    detail: str,
    code: str,
    field: str | None = None,
) -> JSONResponse:
    return JSONResponse(
        status_code=status_code,
        content={"detail": detail, "code": code, "field": field},
    )


@asynccontextmanager
async def lifespan(application: FastAPI) -> AsyncIterator[None]:
    if application.state.restore_on_startup:
        application.state.warehouse_service.restore()
    yield


def create_app(
    simulator: WarehouseSimulator | None = None,
    *,
    service: WarehouseService | None = None,
    restore_on_startup: bool = True,
) -> FastAPI:
    """Build an application with one service and one simulator instance."""
    if service is None:
        if simulator is None:
            simulator = WarehouseSimulator(
                max_queue_size=DEFAULT_API_MAX_QUEUE_SIZE,
                valid_zones=DEFAULT_API_VALID_ZONES,
            )
        service = WarehouseService(simulator)

    application = FastAPI(
        title="Warehouse Automation Simulator",
        version=__version__,
        description=(
            "Educational HTTP API for a software-only warehouse conveyor and "
            "sorting simulation. It does not control real equipment."
        ),
        lifespan=lifespan,
    )
    application.state.warehouse_service = service
    application.state.restore_on_startup = restore_on_startup
    application.include_router(router)

    @application.exception_handler(DuplicateItemError)
    async def duplicate_item_handler(
        _: Request, exc: DuplicateItemError
    ) -> JSONResponse:
        return _error_response(
            409,
            str(exc),
            "duplicate_item_id",
            "item_id",
        )

    @application.exception_handler(QueueCapacityExceeded)
    async def queue_capacity_handler(
        _: Request, exc: QueueCapacityExceeded
    ) -> JSONResponse:
        return _error_response(
            409,
            str(exc),
            "queue_capacity_exceeded",
        )

    @application.exception_handler(InvalidStateTransition)
    async def invalid_state_handler(
        _: Request, exc: InvalidStateTransition
    ) -> JSONResponse:
        return _error_response(
            409,
            str(exc),
            "invalid_state_transition",
        )

    @application.exception_handler(ItemNotFoundError)
    async def item_not_found_handler(
        _: Request,
        exc: ItemNotFoundError,
    ) -> JSONResponse:
        return _error_response(
            404,
            str(exc),
            "item_not_found",
            "item_id",
        )

    @application.exception_handler(InvalidHistoryRangeError)
    async def invalid_history_range_handler(
        _: Request,
        exc: InvalidHistoryRangeError,
    ) -> JSONResponse:
        return _error_response(
            422,
            str(exc),
            "validation_error",
            "processed_from",
        )

    @application.exception_handler(RequestValidationError)
    async def validation_error_handler(
        _: Request,
        exc: RequestValidationError,
    ) -> JSONResponse:
        errors = exc.errors()
        barcode_error = next(
            (
                error
                for error in errors
                if error.get("type") == "invalid_barcode"
            ),
            None,
        )
        if barcode_error is not None:
            return _error_response(
                422,
                "Barcode format is invalid",
                "invalid_barcode",
                "barcode",
            )

        first = errors[0] if errors else {}
        location = first.get("loc", ())
        field = ".".join(
            str(part)
            for part in location
            if part not in {"body", "query", "path"}
        ) or None
        return _error_response(
            422,
            "Request validation failed",
            "validation_error",
            field,
        )

    @application.exception_handler(ValueError)
    async def value_error_handler(_: Request, exc: ValueError) -> JSONResponse:
        return _error_response(400, str(exc), "invalid_request")

    return application


app = create_app()