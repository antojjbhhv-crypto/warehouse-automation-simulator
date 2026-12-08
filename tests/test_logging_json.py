"""Tests for structured JSON logging (Week 7 contract)."""

from __future__ import annotations

import json
import logging
from collections.abc import Generator
from contextlib import contextmanager

import pytest
from fastapi.testclient import TestClient

from warehouse_automation.api.main import create_app
from warehouse_automation.logging.json_logging import (
    JsonFormatter,
    new_request_id,
    normalize_request_id,
    utc_now_iso,
)
from warehouse_automation.simulator.engine import WarehouseSimulator


class _Handler(logging.Handler):
    def __init__(self) -> None:
        super().__init__(level=logging.DEBUG)
        self.records: list[logging.LogRecord] = []

    def emit(self, record: logging.LogRecord) -> None:
        self.records.append(record)


@contextmanager
def _attach_handler() -> Generator[_Handler, None, None]:
    """Attach a capturing handler to the ``warehouse_automation`` logger."""
    handler = _Handler()
    logger = logging.getLogger("warehouse_automation")
    logger.handlers.append(handler)
    try:
        yield handler
    finally:
        if handler in logger.handlers:
            logger.handlers.remove(handler)


@pytest.fixture
def log_handler() -> Generator[_Handler, None, None]:
    with _attach_handler() as handler:
        yield handler


@contextmanager
def _capturing_app() -> Generator[tuple[TestClient, _Handler], None, None]:
    """Create an app and attach a capturing handler AFTER ``setup_logging``."""
    app = create_app(
        simulator=WarehouseSimulator(
            max_queue_size=5, valid_zones=frozenset({"A", "B", "C"})
        ),
        restore_on_startup=False,
    )
    with _attach_handler() as handler:
        with TestClient(app) as client:
            yield client, handler


def _lines(handler: _Handler) -> list[dict[str, object]]:
    formatter = JsonFormatter()
    return [
        json.loads(formatter.format(record))
        for record in handler.records
    ]


def test_utc_now_iso_ends_with_z() -> None:
    value = utc_now_iso()
    assert value.endswith("Z")
    assert value[10] == "T"
    assert len(value) == 24


def test_normalize_request_id_accepts_valid() -> None:
    assert normalize_request_id("abc-123-XYZ") == "abc-123-XYZ"


def test_normalize_request_id_rejects_invalid() -> None:
    assert normalize_request_id(None) is None
    assert normalize_request_id("") is None
    assert normalize_request_id("   ") is None
    assert normalize_request_id("to!o@long" * 20) is None
    assert normalize_request_id("bad id with spaces") is None
    assert normalize_request_id("semi;colon") is None
    # Underscore is NOT in the allowed character set.
    assert normalize_request_id("abc-123_XYZ") is None


def test_new_request_id_is_hex_and_unique() -> None:
    first = new_request_id()
    second = new_request_id()
    assert len(first) == 32
    assert first != second
    int(first, 16)


def test_formatter_json_structure(log_handler: _Handler) -> None:
    logger = logging.getLogger("warehouse_automation.api")
    log_event = logger.info
    log_event(
        "http_request",
        extra={
            "request_id": "rid-1",
            "method": "GET",
            "path": "/health",
            "status": 200,
            "duration_ms": 5,
        },
    )
    records = _lines(log_handler)
    assert len(records) == 1
    record = records[0]
    assert record["service"] == "api"
    assert record["level"] == "INFO"
    assert record["event"] == "http_request"
    assert record["request_id"] == "rid-1"
    assert record["method"] == "GET"
    assert record["path"] == "/health"
    assert record["status"] == 200
    assert record["duration_ms"] == 5
    assert str(record["ts"]).endswith("Z")
    # All agreed fields are present; not-applicable ones are null.
    for field in (
        "item_id",
        "operation_id",
        "assigned_zone",
        "state",
        "error_code",
        "detail",
    ):
        assert field in record
        assert record[field] is None


def test_formatter_emits_valid_json_for_all_contract_fields(
    log_handler: _Handler,
) -> None:
    logger = logging.getLogger("warehouse_automation.api")
    logger.info(
        "item_sorted",
        extra={
            "request_id": "rid-2",
            "method": "POST",
            "path": "/api/v1/step",
            "status": 200,
            "duration_ms": 3,
            "item_id": "ITEM-9",
            "operation_id": 7,
            "assigned_zone": "B",
            "state": "sorted",
            "error_code": None,
            "detail": None,
        },
    )
    (record,) = _lines(log_handler)
    assert record["item_id"] == "ITEM-9"
    assert record["operation_id"] == 7
    assert record["assigned_zone"] == "B"
    assert record["state"] == "sorted"
    assert record["detail"] is None
    json.dumps(record)  # must round-trip as JSON


def test_middleware_sets_request_id_and_header() -> None:
    with _capturing_app() as (client, _):
        response = client.get("/health")
        assert response.status_code == 200
        request_id = response.headers.get("X-Request-ID")
        assert request_id is not None
        assert len(request_id) == 32


def test_middleware_honors_incoming_request_id() -> None:
    with _capturing_app() as (client, _):
        response = client.get(
            "/health", headers={"X-Request-ID": "php-generated-rid-42"}
        )
        assert response.headers.get("X-Request-ID") == "php-generated-rid-42"


def test_middleware_replaces_invalid_request_id() -> None:
    with _capturing_app() as (client, _):
        response = client.get(
            "/health", headers={"X-Request-ID": "bad;id with spaces"}
        )
        header_value = response.headers.get("X-Request-ID")
        assert header_value is not None
        assert len(header_value) == 32


def test_middleware_replaces_underscore_request_id() -> None:
    with _capturing_app() as (client, _):
        response = client.get(
            "/health", headers={"X-Request-ID": "abc-123_XYZ"}
        )
        header_value = response.headers.get("X-Request-ID")
        assert header_value is not None
        assert len(header_value) == 32
        assert "_" not in header_value


@pytest.mark.integration
def test_api_error_event_logged_without_secrets(
    clean_test_database: None,
) -> None:
    with _capturing_app() as (client, handler):
        response = client.get("/api/v1/items/NOT-FOUND-ITEM")
        assert response.status_code == 404

    records = _lines(handler)
    error_records = [
        r for r in records if r["event"] == "api_error"
    ]
    assert len(error_records) == 1
    error = error_records[0]
    assert error["error_code"] == "item_not_found"
    assert error["status"] == 404
    payload = json.dumps(error).lower()
    assert "password" not in payload
    assert "token" not in payload
    assert "secret" not in payload


@pytest.mark.integration
def test_http_request_logged_and_api_error_distinct(
    clean_test_database: None,
) -> None:
    with _capturing_app() as (client, handler):
        client.get("/api/v1/items/NOT-FOUND-ITEM")

    events = [r["event"] for r in _lines(handler)]
    assert events.count("http_request") >= 1
    assert events.count("api_error") == 1


@pytest.mark.integration
def test_emergency_stop_reason_not_logged(
    clean_test_database: None,
) -> None:
    secret_reason = "TOPSECRET-REASON-xyz"
    with _capturing_app() as (client, handler):
        response = client.post(
            "/api/v1/emergency-stop",
            json={"reason": secret_reason},
        )
        assert response.status_code == 200

    payload = json.dumps(_lines(handler))
    assert secret_reason not in payload


@pytest.mark.integration
def test_item_id_not_leaked_into_detail(
    clean_test_database: None,
) -> None:
    secret_item = "SECRET-ITEM-CANARY-42"
    with _capturing_app() as (client, handler):
        response = client.get(f"/api/v1/items/{secret_item}")
        assert response.status_code == 404

    records = _lines(handler)
    error = next(r for r in records if r["event"] == "api_error")
    # Item id goes into its dedicated field, never into detail.
    assert error["item_id"] == secret_item
    assert error["detail"] == "Warehouse item not found"
    assert secret_item not in str(error["detail"])


@pytest.mark.integration
def test_conveyor_state_logs_real_state_after_start(
    clean_test_database: None,
) -> None:
    with _capturing_app() as (client, handler):
        response = client.post("/api/v1/start")
        assert response.status_code == 200
        assert response.json()["conveyor_state"] == "running"

    records = _lines(handler)
    events = [r for r in records if r["event"] == "conveyor_state"]
    assert len(events) == 1
    assert events[0]["state"] == "running"


@pytest.mark.integration
def test_conveyor_state_logs_real_state_after_stop(
    clean_test_database: None,
) -> None:
    with _capturing_app() as (client, handler):
        assert client.post("/api/v1/start").status_code == 200
        response = client.post("/api/v1/stop")
        assert response.status_code == 200
        assert response.json()["conveyor_state"] == "stopped"

    records = _lines(handler)
    events = [r for r in records if r["event"] == "conveyor_state"]
    assert len(events) == 2
    assert [e["state"] for e in events] == ["running", "stopped"]


@pytest.mark.integration
def test_conveyor_state_logs_real_state_after_reset_fault(
    clean_test_database: None,
) -> None:
    with _capturing_app() as (client, handler):
        assert client.post("/api/v1/start").status_code == 200
        assert client.post("/api/v1/emergency-stop").status_code == 200
        response = client.post("/api/v1/reset-fault")
        assert response.status_code == 200
        assert response.json()["conveyor_state"] == "stopped"

    records = _lines(handler)
    events = [r for r in records if r["event"] == "conveyor_state"]
    assert len(events) == 3
    assert [e["state"] for e in events] == [
        "running",
        "emergency_stop",
        "stopped",
    ]


@pytest.mark.integration
def test_conveyor_state_logs_real_state_after_emergency_stop(
    clean_test_database: None,
) -> None:
    with _capturing_app() as (client, handler):
        assert client.post("/api/v1/start").status_code == 200
        response = client.post("/api/v1/emergency-stop")
        assert response.status_code == 200
        assert response.json()["conveyor_state"] == "emergency_stop"

    records = _lines(handler)
    events = [r for r in records if r["event"] == "conveyor_state"]
    assert len(events) == 2
    assert events[-1]["state"] == "emergency_stop"


def test_http_exception_preserves_allow_header_on_405() -> None:
    with _capturing_app() as (client, handler):
        response = client.put("/api/v1/items/SOME-ITEM")
        assert response.status_code == 405
        assert response.json()["detail"] == "Method Not Allowed"
        assert response.headers.get("allow") == "GET"

    records = _lines(handler)
    errors = [r for r in records if r["event"] == "api_error"]
    assert len(errors) == 1
    assert errors[0]["error_code"] == "http_error"
    assert errors[0]["status"] == 405


@pytest.mark.integration
def test_http_exception_step_empty_queue_logged(
    clean_test_database: None,
) -> None:
    with _capturing_app() as (client, handler):
        # Conveyor must be running for step to reach the empty-queue check.
        assert client.post("/api/v1/start").status_code == 200
        response = client.post("/api/v1/step")
        assert response.status_code == 404
        assert response.json()["detail"] == "No items in queue"

    records = _lines(handler)
    errors = [r for r in records if r["event"] == "api_error"]
    # Only the step 404 produces api_error; start emits conveyor_state.
    assert len(errors) == 1
    assert errors[0]["error_code"] == "http_error"
    assert errors[0]["status"] == 404
    # Log detail is static; the HTTP message never leaks into the log.
    payload = json.dumps(records)
    assert errors[0]["detail"] == "Request failed"
    assert "No items in queue" not in payload


def _app_with_crash_route() -> tuple[TestClient, _Handler]:
    """App plus a route that raises an unhandled exception."""
    handler = _Handler()
    app = create_app(
        simulator=WarehouseSimulator(
            max_queue_size=5, valid_zones=frozenset({"A", "B", "C"})
        ),
        restore_on_startup=False,
    )

    def crash() -> None:
        raise RuntimeError("confidential crash detail")

    app.add_api_route("/crash", crash, methods=["GET"])
    logging.getLogger("warehouse_automation").handlers.append(handler)
    return TestClient(app, raise_server_exceptions=False), handler


def test_unhandled_exception_logged_cleanly() -> None:
    client, handler = _app_with_crash_route()
    with client:
        response = client.get("/crash")
        assert response.status_code == 500

    request_id = response.headers.get("X-Request-ID")
    assert request_id is not None
    assert len(request_id) == 32

    records = _lines(handler)
    http_requests = [r for r in records if r["event"] == "http_request"]
    unhandled = [r for r in records if r["event"] == "unhandled_error"]
    assert len(http_requests) == 1
    assert len(unhandled) == 1
    assert http_requests[0]["status"] == 500
    assert http_requests[0]["request_id"] == request_id
    assert unhandled[0]["request_id"] == request_id

    payload = json.dumps(records)
    # No traceback and no arbitrary exception text in the logs.
    assert "confidential crash detail" not in payload
    assert "Traceback" not in payload
    assert "at 0x" not in payload
    assert "password" not in payload.lower()