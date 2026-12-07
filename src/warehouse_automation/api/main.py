"""FastAPI application factory for the warehouse simulator."""

from __future__ import annotations

import logging
from collections.abc import AsyncIterator
from contextlib import asynccontextmanager

from fastapi import FastAPI, Request
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse
from starlette.exceptions import HTTPException as StarletteHTTPException

from warehouse_automation import __version__
from warehouse_automation.api.middleware import RequestContextMiddleware
from warehouse_automation.api.routes import InvalidHistoryRangeError, router
from warehouse_automation.domain.models import (
    DuplicateItemError,
    InvalidStateTransition,
    ItemNotFoundError,
    QueueCapacityExceeded,
)
from warehouse_automation.logging.json_logging import log_event, setup_logging
from warehouse_automation.services import WarehouseService
from warehouse_automation.simulator.engine import WarehouseSimulator

_logger = logging.getLogger("warehouse_automation.api")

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
    application.add_middleware(RequestContextMiddleware)
    setup_logging()

    @application.exception_handler(DuplicateItemError)
    async def duplicate_item_handler(
        request: Request, exc: DuplicateItemError
    ) -> JSONResponse:
        log_event(
            _logger,
            logging.INFO,
            "api_error",
            request_id=getattr(request.state, "request_id", None),
            method=request.method,
            path=request.url.path,
            status=409,
            error_code="duplicate_item_id",
            item_id=getattr(exc, "item_id", None),
            detail="Item already exists",
        )
        return _error_response(
            409,
            str(exc),
            "duplicate_item_id",
            "item_id",
        )

    @application.exception_handler(QueueCapacityExceeded)
    async def queue_capacity_handler(
        request: Request, exc: QueueCapacityExceeded
    ) -> JSONResponse:
        log_event(
            _logger,
            logging.INFO,
            "api_error",
            request_id=getattr(request.state, "request_id", None),
            method=request.method,
            path=request.url.path,
            status=409,
            error_code="queue_capacity_exceeded",
            detail="Queue capacity exceeded",
        )
        return _error_response(
            409,
            str(exc),
            "queue_capacity_exceeded",
        )

    @application.exception_handler(InvalidStateTransition)
    async def invalid_state_handler(
        request: Request, exc: InvalidStateTransition
    ) -> JSONResponse:
        log_event(
            _logger,
            logging.INFO,
            "api_error",
            request_id=getattr(request.state, "request_id", None),
            method=request.method,
            path=request.url.path,
            status=409,
            error_code="invalid_state_transition",
            detail="Invalid state transition",
        )
        return _error_response(
            409,
            str(exc),
            "invalid_state_transition",
        )

    @application.exception_handler(ItemNotFoundError)
    async def item_not_found_handler(
        request: Request,
        exc: ItemNotFoundError,
    ) -> JSONResponse:
        log_event(
            _logger,
            logging.INFO,
            "api_error",
            request_id=getattr(request.state, "request_id", None),
            method=request.method,
            path=request.url.path,
            status=404,
            error_code="item_not_found",
            item_id=exc.item_id,
            detail="Warehouse item not found",
        )
        return _error_response(
            404,
            str(exc),
            "item_not_found",
            "item_id",
        )

    @application.exception_handler(InvalidHistoryRangeError)
    async def invalid_history_range_handler(
        request: Request,
        exc: InvalidHistoryRangeError,
    ) -> JSONResponse:
        log_event(
            _logger,
            logging.INFO,
            "api_error",
            request_id=getattr(request.state, "request_id", None),
            method=request.method,
            path=request.url.path,
            status=422,
            error_code="validation_error",
            detail="Invalid history range",
        )
        return _error_response(
            422,
            str(exc),
            "validation_error",
            "processed_from",
        )

    @application.exception_handler(RequestValidationError)
    async def validation_error_handler(
        request: Request,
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
            log_event(
                _logger,
                logging.INFO,
                "api_error",
                request_id=getattr(request.state, "request_id", None),
                method=request.method,
                path=request.url.path,
                status=422,
                error_code="invalid_barcode",
                detail="Barcode format is invalid",
            )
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
        log_event(
            _logger,
            logging.INFO,
            "api_error",
            request_id=getattr(request.state, "request_id", None),
            method=request.method,
            path=request.url.path,
            status=422,
            error_code="validation_error",
            detail="Request validation failed",
        )
        return _error_response(
            422,
            "Request validation failed",
            "validation_error",
            field,
        )

    @application.exception_handler(StarletteHTTPException)
    async def http_exception_handler(
        request: Request, exc: StarletteHTTPException
    ) -> JSONResponse:
        # Static, safe detail for the log; the HTTP response is left intact,
        # including any original headers (e.g. ``Allow`` on 405).
        log_event(
            _logger,
            logging.INFO,
            "api_error",
            request_id=getattr(request.state, "request_id", None),
            method=request.method,
            path=request.url.path,
            status=exc.status_code,
            error_code="http_error",
            detail="Request failed",
        )
        return JSONResponse(
            status_code=exc.status_code,
            content={"detail": exc.detail},
            headers=exc.headers,
        )

    @application.exception_handler(ValueError)
    async def value_error_handler(
        request: Request, exc: ValueError
    ) -> JSONResponse:
        log_event(
            _logger,
            logging.INFO,
            "api_error",
            request_id=getattr(request.state, "request_id", None),
            method=request.method,
            path=request.url.path,
            status=400,
            error_code="invalid_request",
            detail="Invalid request",
        )
        return _error_response(400, str(exc), "invalid_request")

    @application.exception_handler(Exception)
    async def unhandled_error_handler(
        request: Request, exc: Exception
    ) -> JSONResponse:
        request_id = getattr(request.state, "request_id", None)
        log_event(
            _logger,
            logging.ERROR,
            "unhandled_error",
            request_id=request_id,
            method=request.method,
            path=request.url.path,
        )
        response = JSONResponse(
            status_code=500,
            content={"detail": "Internal server error"},
        )
        if request_id is not None:
            response.headers["X-Request-ID"] = request_id
        return response

    return application


app = create_app()