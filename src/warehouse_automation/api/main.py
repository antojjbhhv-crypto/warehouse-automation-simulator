"""FastAPI application factory for the warehouse simulator."""

from __future__ import annotations

import threading

from fastapi import FastAPI, Request
from fastapi.responses import JSONResponse

from warehouse_automation import __version__
from warehouse_automation.api.routes import router
from warehouse_automation.domain.models import (
    DuplicateItemError,
    InvalidStateTransition,
    QueueCapacityExceeded,
)
from warehouse_automation.simulator.engine import WarehouseSimulator

DEFAULT_API_VALID_ZONES = frozenset({"A", "B", "C"})
DEFAULT_API_MAX_QUEUE_SIZE = 5


def create_app(simulator: WarehouseSimulator | None = None) -> FastAPI:
    """Build an application with one simulator instance and a mutation lock."""
    application = FastAPI(
        title="Warehouse Automation Simulator",
        version=__version__,
        description=(
            "Educational HTTP API for a software-only warehouse conveyor and "
            "sorting simulation. It does not control real equipment."
        ),
    )
    application.state.simulator = (
        simulator
        if simulator is not None
        else WarehouseSimulator(
            max_queue_size=DEFAULT_API_MAX_QUEUE_SIZE,
            valid_zones=DEFAULT_API_VALID_ZONES,
        )
    )
    application.state.simulator_lock = threading.Lock()
    application.include_router(router)

    @application.exception_handler(DuplicateItemError)
    async def duplicate_item_handler(
        _: Request, exc: DuplicateItemError
    ) -> JSONResponse:
        return JSONResponse(status_code=409, content={"detail": str(exc)})

    @application.exception_handler(QueueCapacityExceeded)
    async def queue_capacity_handler(
        _: Request, exc: QueueCapacityExceeded
    ) -> JSONResponse:
        return JSONResponse(status_code=409, content={"detail": str(exc)})

    @application.exception_handler(InvalidStateTransition)
    async def invalid_state_handler(
        _: Request, exc: InvalidStateTransition
    ) -> JSONResponse:
        return JSONResponse(status_code=409, content={"detail": str(exc)})

    @application.exception_handler(ValueError)
    async def value_error_handler(_: Request, exc: ValueError) -> JSONResponse:
        return JSONResponse(status_code=400, content={"detail": str(exc)})

    return application


app = create_app()
