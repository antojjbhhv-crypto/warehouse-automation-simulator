"""HTTP middleware: request correlation and structured request logging.

Contract (Week 7): every request gets a ``request_id`` that is propagated
through the response header and into all log events of that request.
Incoming ``X-Request-ID`` is accepted only when it matches the allowed
format; otherwise a fresh UUID is generated.
"""

from __future__ import annotations

import logging
import time

from starlette.middleware.base import BaseHTTPMiddleware
from starlette.requests import Request
from starlette.responses import Response

from warehouse_automation.logging.json_logging import (
    log_event,
    new_request_id,
    normalize_request_id,
)

REQUEST_ID_HEADER = "X-Request-ID"

_logger = logging.getLogger("warehouse_automation.api")


class RequestContextMiddleware(BaseHTTPMiddleware):
    """Attach a request ID and log exactly one ``http_request`` event.

    Unhandled exceptions are turned into a 500 response by the application's
    ``Exception`` handler (which logs ``unhandled_error`` and returns the
    ``X-Request-ID`` header); this middleware only sees the resulting
    response, so it logs the request exactly once with status 500.
    """

    async def dispatch(self, request: Request, call_next: object) -> Response:
        request_id = normalize_request_id(
            request.headers.get(REQUEST_ID_HEADER)
        )
        if request_id is None:
            request_id = new_request_id()
        request.state.request_id = request_id

        started = time.perf_counter()
        status = 500
        try:
            response = await call_next(request)  # type: ignore[arg-type]
            status = response.status_code
        except Exception:
            # Not handled by the app's Exception handler for some reason:
            # log the request and re-raise. No exception text is logged.
            status = 500
            raise
        finally:
            duration_ms = int((time.perf_counter() - started) * 1000)
            log_event(
                _logger,
                logging.INFO,
                "http_request",
                request_id=request_id,
                method=request.method,
                path=request.url.path,
                status=status,
                duration_ms=duration_ms,
                error_code="unhandled_error" if status == 500 else None,
            )
        response.headers[REQUEST_ID_HEADER] = request_id
        return response