"""Structured logging for the warehouse API.

Contract (Week 7, docs/week7/contract.md):

- one JSON object per line;
- fields: ts, level, service, event, request_id, method, path, status,
  duration_ms, item_id, operation_id, error_code, detail;
- timestamps are ISO 8601 UTC with milliseconds and a trailing ``Z``;
- level is controlled by ``LOG_LEVEL`` (DEBUG/INFO/WARNING/ERROR,
  defaults to INFO; unknown values fall back to INFO with a warning);
- no passwords, tokens, DSNs or arbitrary user text are ever logged.
"""

from __future__ import annotations

import json
import logging
import os
import re
import uuid
from datetime import UTC, datetime
from typing import Any

SERVICE_NAME = "api"

VALID_LEVELS = {
    "DEBUG": logging.DEBUG,
    "INFO": logging.INFO,
    "WARNING": logging.WARNING,
    "ERROR": logging.ERROR,
}

# Incoming X-Request-ID: limit length and allowed characters.
REQUEST_ID_RE = re.compile(r"^[0-9A-Za-z-]{1,64}$")


def utc_now_iso() -> str:
    """Return the current UTC time as ``YYYY-MM-DDTHH:MM:SS.mmmZ``."""
    now = datetime.now(UTC)
    return now.strftime("%Y-%m-%dT%H:%M:%S.") + f"{now.microsecond // 1000:03d}Z"


def new_request_id() -> str:
    """Generate a fresh request correlation ID."""
    return uuid.uuid4().hex


def normalize_request_id(value: str | None) -> str | None:
    """Validate an incoming request ID; return it or ``None`` if invalid."""
    if value is None:
        return None
    value = value.strip()
    if not value or not REQUEST_ID_RE.fullmatch(value):
        return None
    return value


class JsonFormatter(logging.Formatter):
    """Format log records as one JSON object per line.

    Every agreed field is always present; fields that are not applicable
    for a record are emitted as ``null`` (contract, section 10).
    """

    FIELD_NAMES = (
        "request_id",
        "method",
        "path",
        "status",
        "duration_ms",
        "item_id",
        "operation_id",
        "assigned_zone",
        "state",
        "error_code",
        "detail",
    )

    def format(self, record: logging.LogRecord) -> str:
        payload: dict[str, Any] = {
            "ts": self._format_timestamp(record),
            "level": record.levelname,
            "service": SERVICE_NAME,
            "event": record.getMessage(),
        }
        for key in self.FIELD_NAMES:
            payload[key] = getattr(record, key, None)
        return json.dumps(payload, ensure_ascii=False, separators=(",", ":"))

    def _format_timestamp(self, record: logging.LogRecord) -> str:
        try:
            dt = datetime.fromtimestamp(record.created, tz=UTC)
            return dt.strftime("%Y-%m-%dT%H:%M:%S.") + (
                f"{dt.microsecond // 1000:03d}Z"
            )
        except (OverflowError, OSError, ValueError):
            return utc_now_iso()


def _resolve_level(name: str | None) -> int:
    if name is None:
        return logging.INFO
    level = VALID_LEVELS.get(name.strip().upper())
    if level is None:
        # Unknown value: fall back to INFO and warn once at startup.
        logging.getLogger("warehouse_automation").warning(
            "invalid LOG_LEVEL=%r, using INFO", name
        )
        return logging.INFO
    return level


def setup_logging(level: str | None = None) -> None:
    """Configure the root ``warehouse_automation`` logger with JSON output.

    Also disables the default Uvicorn access logger: request events are
    emitted by ``RequestContextMiddleware`` as structured ``http_request``
    records, so the plain-text access log would duplicate them.
    """
    handler = logging.StreamHandler()
    handler.setFormatter(JsonFormatter())
    logger = logging.getLogger("warehouse_automation")
    logger.handlers.clear()
    logger.addHandler(handler)
    logger.setLevel(_resolve_level(os.environ.get("LOG_LEVEL", level)))
    logger.propagate = False

    access = logging.getLogger("uvicorn.access")
    access.handlers.clear()
    access.addHandler(logging.NullHandler())
    access.propagate = False


def log_event(
    logger: logging.Logger,
    level: int,
    event: str,
    *,
    request_id: str | None = None,
    method: str | None = None,
    path: str | None = None,
    status: int | None = None,
    duration_ms: int | None = None,
    item_id: str | None = None,
    operation_id: int | None = None,
    assigned_zone: str | None = None,
    state: str | None = None,
    error_code: str | None = None,
    detail: str | None = None,
) -> None:
    """Emit one structured event on ``logger``."""
    logger.log(
        level,
        event,
        extra={
            "request_id": request_id,
            "method": method,
            "path": path,
            "status": status,
            "duration_ms": duration_ms,
            "item_id": item_id,
            "operation_id": operation_id,
            "assigned_zone": assigned_zone,
            "state": state,
            "error_code": error_code,
            "detail": detail,
        },
    )