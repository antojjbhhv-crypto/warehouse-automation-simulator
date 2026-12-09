from __future__ import annotations

from datetime import UTC, datetime

import pytest
from fastapi.testclient import TestClient
from sqlalchemy import func, select
from sqlalchemy.orm import Session, sessionmaker

from warehouse_automation.api.main import create_app
from warehouse_automation.persistence.models import (
    SortingOperation,
    WarehouseItemRecord,
)
from warehouse_automation.persistence.unit_of_work import UnitOfWork
from warehouse_automation.services import WarehouseService
from warehouse_automation.simulator.engine import WarehouseSimulator

pytestmark = pytest.mark.integration


@pytest.fixture
def simulator() -> WarehouseSimulator:
    return WarehouseSimulator(max_queue_size=2, valid_zones={"A", "B", "C"})


@pytest.fixture
def service(
    simulator: WarehouseSimulator,
    test_session_factory: sessionmaker[Session],
    clean_test_database: None,
) -> WarehouseService:
    return WarehouseService(
        simulator,
        unit_of_work_factory=lambda: UnitOfWork(test_session_factory),
    )


@pytest.fixture
def client(service: WarehouseService) -> TestClient:
    application = create_app(service=service, restore_on_startup=False)
    with TestClient(application) as test_client:
        yield test_client


def process_item(
    client: TestClient,
    item_id: str,
    barcode: str,
    zone: str,
) -> None:
    response = client.post(
        "/api/v1/items",
        json={
            "item_id": item_id,
            "barcode": barcode,
            "destination_zone": zone,
        },
    )
    assert response.status_code == 201
    assert client.post("/api/v1/step").status_code == 200


def seed_history(
    test_session_factory: sessionmaker[Session],
) -> None:
    with test_session_factory() as session:
        session.add_all(
            [
                WarehouseItemRecord(
                    item_id="ITEM-001",
                    barcode="SKU-AAA-001",
                    requested_zone="A",
                ),
                WarehouseItemRecord(
                    item_id="ITEM-002",
                    barcode="SKU-BBB-002",
                    requested_zone="B",
                ),
                WarehouseItemRecord(
                    item_id="ITEM-003",
                    barcode="SKU-AAA-003",
                    requested_zone="A",
                ),
                SortingOperation(
                    item_id="ITEM-001",
                    requested_zone="A",
                    assigned_zone="A",
                    result="sorted",
                    processed_at=datetime(2026, 12, 7, 10, 0, tzinfo=UTC),
                ),
                SortingOperation(
                    item_id="ITEM-002",
                    requested_zone="Z",
                    assigned_zone="REJECT",
                    result="rejected",
                    processed_at=datetime(2026, 12, 7, 11, 0, tzinfo=UTC),
                ),
                SortingOperation(
                    item_id="ITEM-003",
                    requested_zone="B",
                    assigned_zone="B",
                    result="sorted",
                    processed_at=datetime(2026, 12, 7, 12, 0, tzinfo=UTC),
                ),
            ]
        )
        session.commit()


def test_health_endpoint(client: TestClient) -> None:
    response = client.get("/health")

    assert response.status_code == 200
    assert response.json()["status"] == "ok"
    assert response.json()["service"] == "warehouse-automation-simulator"
    assert response.json()["version"] == "0.2.1"


def test_config_exposes_abc_zones(client: TestClient) -> None:
    response = client.get("/api/v1/config")

    assert response.status_code == 200
    assert response.json() == {
        "valid_zones": ["A", "B", "C"],
        "max_queue_size": 2,
        "barcode_prefix": "SKU-",
    }


def test_add_item_and_read_queue_status(client: TestClient) -> None:
    response = client.post(
        "/api/v1/items",
        json={"item_id": "ITEM-001", "barcode": "SKU-123456", "destination_zone": "A"},
    )

    assert response.status_code == 201
    body = response.json()
    assert body["item_id"] == "ITEM-001"
    assert body["requested_zone"] == "A"
    assert body["status"] == "waiting"
    assert body["assigned_zone"] is None

    status = client.get("/api/v1/status").json()
    assert status["conveyor_state"] == "stopped"
    assert status["queue_size"] == 1
    assert status["pending_item_ids"] == ["ITEM-001"]


def test_get_item_returns_waiting_item(client: TestClient) -> None:
    response = client.post(
        "/api/v1/items",
        json={
            "item_id": "ITEM-001",
            "barcode": "SKU-123456",
            "destination_zone": "A",
        },
    )
    assert response.status_code == 201

    response = client.get("/api/v1/items/ITEM-001")

    assert response.status_code == 200
    body = response.json()
    assert body["item_id"] == "ITEM-001"
    assert body["barcode"] == "SKU-123456"
    assert body["requested_zone"] == "A"
    assert body["status"] == "waiting"
    assert body["assigned_zone"] is None
    assert isinstance(body["queue_sequence"], int)
    assert body["created_at"].endswith(("+00:00", "Z"))


def test_get_item_returns_sorted_status(client: TestClient) -> None:
    assert client.post("/api/v1/start").status_code == 200
    assert client.post(
        "/api/v1/items",
        json={
            "item_id": "ITEM-001",
            "barcode": "SKU-123456",
            "destination_zone": "A",
        },
    ).status_code == 201
    assert client.post("/api/v1/step").status_code == 200

    response = client.get("/api/v1/items/ITEM-001")

    assert response.status_code == 200
    body = response.json()
    assert body["status"] == "sorted"
    assert body["assigned_zone"] == "A"


def test_get_item_returns_rejected_status(client: TestClient) -> None:
    assert client.post("/api/v1/start").status_code == 200
    assert client.post(
        "/api/v1/items",
        json={
            "item_id": "ITEM-001",
            "barcode": "SKU-123456",
            "destination_zone": "Z",
        },
    ).status_code == 201
    assert client.post("/api/v1/step").status_code == 200

    response = client.get("/api/v1/items/ITEM-001")

    assert response.status_code == 200
    body = response.json()
    assert body["status"] == "rejected"
    assert body["assigned_zone"] == "REJECT"


def test_get_item_returns_structured_not_found(client: TestClient) -> None:
    response = client.get("/api/v1/items/UNKNOWN")

    assert response.status_code == 404
    assert response.json() == {
        "detail": "Warehouse item not found: UNKNOWN",
        "code": "item_not_found",
        "field": "item_id",
    }


def test_get_item_rejects_too_long_id(client: TestClient) -> None:
    response = client.get("/api/v1/items/" + "x" * 65)

    assert response.status_code == 422
    assert response.json()["code"] == "validation_error"
    assert response.json()["field"] == "item_id"


def test_get_item_rejects_empty_id(client: TestClient) -> None:
    response = client.get("/api/v1/items/")

    assert response.status_code == 422
    assert response.json()["code"] == "validation_error"
    assert response.json()["field"] == "item_id"


def test_get_item_is_repeatable(client: TestClient) -> None:
    assert client.post(
        "/api/v1/items",
        json={
            "item_id": "ITEM-001",
            "barcode": "SKU-123456",
            "destination_zone": "A",
        },
    ).status_code == 201

    first = client.get("/api/v1/items/ITEM-001")
    second = client.get("/api/v1/items/ITEM-001")

    assert first.status_code == 200
    assert second.status_code == 200
    assert first.json() == second.json()


def test_get_item_does_not_mutate_state(
    client: TestClient,
    test_session_factory: sessionmaker[Session],
) -> None:
    assert client.post(
        "/api/v1/items",
        json={
            "item_id": "ITEM-001",
            "barcode": "SKU-123456",
            "destination_zone": "A",
        },
    ).status_code == 201

    before_status = client.get("/api/v1/status").json()
    before_items = client.get("/api/v1/items").json()
    with test_session_factory() as session:
        record = session.get(WarehouseItemRecord, "ITEM-001")
        assert record is not None
        before_record = (
            record.status,
            record.assigned_zone,
            record.queue_sequence,
        )

    assert client.get("/api/v1/items/ITEM-001").status_code == 200

    after_status = client.get("/api/v1/status").json()
    after_items = client.get("/api/v1/items").json()
    with test_session_factory() as session:
        record = session.get(WarehouseItemRecord, "ITEM-001")
        assert record is not None
        after_record = (
            record.status,
            record.assigned_zone,
            record.queue_sequence,
        )

    assert before_status == after_status
    assert before_items == after_items
    assert before_record == after_record


def test_list_items_returns_empty_page(client: TestClient) -> None:
    response = client.get("/api/v1/items")

    assert response.status_code == 200
    assert response.json() == {
        "items": [],
        "total": 0,
        "limit": 50,
        "offset": 0,
    }


def test_list_items_returns_persisted_items_in_fifo_order(
    client: TestClient,
) -> None:
    first = {"item_id": "ITEM-001", "barcode": "SKU-123456", "destination_zone": "A"}
    second = {"item_id": "ITEM-002", "barcode": "SKU-654321", "destination_zone": "B"}
    assert client.post("/api/v1/items", json=first).status_code == 201
    assert client.post("/api/v1/items", json=second).status_code == 201

    response = client.get("/api/v1/items")

    assert response.status_code == 200
    body = response.json()
    assert body["total"] == 2
    assert [item["item_id"] for item in body["items"]] == ["ITEM-001", "ITEM-002"]
    first_item = body["items"][0]
    assert first_item["requested_zone"] == "A"
    assert first_item["status"] == "waiting"
    assert first_item["assigned_zone"] is None
    assert first_item["queue_sequence"] == 1
    assert first_item["created_at"]


def test_list_items_supports_pagination(client: TestClient) -> None:
    for item_id in ("ITEM-001", "ITEM-002"):
        response = client.post(
            "/api/v1/items",
            json={
                "item_id": item_id,
                "barcode": f"SKU-{item_id}",
                "destination_zone": "A",
            },
        )
        assert response.status_code == 201

    response = client.get("/api/v1/items?limit=1&offset=1")

    assert response.status_code == 200
    body = response.json()
    assert body["total"] == 2
    assert body["limit"] == 1
    assert body["offset"] == 1
    assert [item["item_id"] for item in body["items"]] == ["ITEM-002"]


def test_list_items_filters_by_query_status_and_zones(
    client: TestClient,
) -> None:
    assert client.post("/api/v1/start").status_code == 200
    first = {"item_id": "ITEM-001", "barcode": "SKU-111111", "destination_zone": "A"}
    second = {"item_id": "ITEM-002", "barcode": "SKU-222222", "destination_zone": "B"}
    assert client.post("/api/v1/items", json=first).status_code == 201
    assert client.post("/api/v1/items", json=second).status_code == 201
    assert client.post("/api/v1/step").status_code == 200
    third = {"item_id": "ITEM-003", "barcode": "SKU-333333", "destination_zone": "Z"}
    assert client.post("/api/v1/items", json=third).status_code == 201
    assert client.post("/api/v1/step").status_code == 200
    fourth = {"item_id": "ITEM-004", "barcode": "SKU-444444", "destination_zone": "A"}
    assert client.post("/api/v1/items", json=fourth).status_code == 201
    assert client.post("/api/v1/step").status_code == 200
    assert client.post("/api/v1/step").status_code == 200

    response = client.get("/api/v1/items", params={"q": "item-00"})
    assert response.status_code == 200
    assert response.json()["total"] == 4
    assert [item["item_id"] for item in response.json()["items"]] == [
        "ITEM-001",
        "ITEM-002",
        "ITEM-003",
        "ITEM-004",
    ]

    response = client.get("/api/v1/items", params={"q": "sku-222"})
    assert response.json()["total"] == 1
    assert response.json()["items"][0]["item_id"] == "ITEM-002"

    response = client.get("/api/v1/items", params={"status": "sorted"})
    assert response.json()["total"] == 3
    assert [item["item_id"] for item in response.json()["items"]] == [
        "ITEM-001",
        "ITEM-002",
        "ITEM-004",
    ]

    response = client.get("/api/v1/items", params={"status": "rejected"})
    assert response.json()["total"] == 1
    assert response.json()["items"][0]["item_id"] == "ITEM-003"

    response = client.get("/api/v1/items", params={"requested_zone": "Z"})
    assert response.json()["total"] == 1
    assert response.json()["items"][0]["item_id"] == "ITEM-003"

    response = client.get("/api/v1/items", params={"assigned_zone": "REJECT"})
    assert response.json()["total"] == 1
    assert response.json()["items"][0]["item_id"] == "ITEM-003"

    response = client.get(
        "/api/v1/items",
        params={"status": "sorted", "requested_zone": "A"},
    )
    assert response.json()["total"] == 2
    assert [item["item_id"] for item in response.json()["items"]] == [
        "ITEM-001",
        "ITEM-004",
    ]

    first_page = client.get(
        "/api/v1/items",
        params={"status": "sorted", "limit": 2, "offset": 0},
    ).json()
    second_page = client.get(
        "/api/v1/items",
        params={"status": "sorted", "limit": 2, "offset": 2},
    ).json()

    assert first_page["total"] == 3
    assert [item["item_id"] for item in first_page["items"]] == [
        "ITEM-001",
        "ITEM-002",
    ]
    assert second_page["total"] == 3
    assert [item["item_id"] for item in second_page["items"]] == ["ITEM-004"]

    empty = client.get("/api/v1/items", params={"q": "missing"})
    assert empty.json() == {
        "items": [],
        "total": 0,
        "limit": 50,
        "offset": 0,
    }

    injection = client.get(
        "/api/v1/items",
        params={"q": "' OR 1=1 --"},
    )
    assert injection.status_code == 200
    assert injection.json()["total"] == 0

    wildcard = client.get("/api/v1/items", params={"q": "%"})
    assert wildcard.status_code == 200
    assert wildcard.json()["total"] == 0


@pytest.mark.parametrize(
    ("params", "field"),
    [
        ({"q": "x" * 129}, "q"),
        ({"status": "unknown"}, "status"),
        ({"requested_zone": "Z" * 33}, "requested_zone"),
        ({"assigned_zone": "A" * 33}, "assigned_zone"),
    ],
)
def test_list_items_rejects_invalid_filters(
    client: TestClient,
    params: dict[str, str],
    field: str,
) -> None:
    response = client.get("/api/v1/items", params=params)

    assert response.status_code == 422
    assert response.json()["code"] == "validation_error"
    assert response.json()["field"] == field


@pytest.mark.parametrize(
    ("query", "field"),
    [
        ("limit=0", "limit"),
        ("limit=201", "limit"),
        ("offset=-1", "offset"),
    ],
)
def test_list_items_rejects_invalid_pagination(
    client: TestClient,
    query: str,
    field: str,
) -> None:
    response = client.get(f"/api/v1/items?{query}")

    assert response.status_code == 422
    assert response.json()["code"] == "validation_error"
    assert response.json()["field"] == field


def test_openapi_validation_errors_reference_error_response(
    client: TestClient,
) -> None:
    response = client.get("/openapi.json")

    assert response.status_code == 200
    paths = response.json()["paths"]

    for path in (
        "/api/v1/items",
        "/api/v1/items/{item_id}",
        "/api/v1/events",
        "/api/v1/sorting-operations",
        "/api/v1/items/{item_id}/operations",
    ):
        schema = paths[path]["get"]["responses"]["422"]["content"][
            "application/json"
        ]["schema"]
        assert schema == {"$ref": "#/components/schemas/ErrorResponse"}


def test_openapi_get_item_contract(client: TestClient) -> None:
    response = client.get("/openapi.json")

    assert response.status_code == 200
    paths = response.json()["paths"]

    operation = paths["/api/v1/items/{item_id}"]["get"]
    assert operation["responses"]["200"]["content"]["application/json"][
        "schema"
    ] == {"$ref": "#/components/schemas/ItemResponse"}
    assert operation["responses"]["404"]["content"]["application/json"][
        "schema"
    ] == {"$ref": "#/components/schemas/ErrorResponse"}
    assert "422" in operation["responses"]

    parameter = next(
        parameter
        for parameter in operation["parameters"]
        if parameter["name"] == "item_id"
    )
    assert parameter["in"] == "path"
    assert parameter["required"] is True
    assert parameter["schema"]["minLength"] == 1
    assert parameter["schema"]["maxLength"] == 64
    assert "/api/v1/items/" not in paths


def test_openapi_items_exposes_filter_parameters(
    client: TestClient,
) -> None:
    response = client.get("/openapi.json")

    assert response.status_code == 200
    parameters = response.json()["paths"]["/api/v1/items"]["get"]["parameters"]
    names = {parameter["name"] for parameter in parameters}

    assert {"q", "status", "requested_zone", "assigned_zone"} <= names


def test_sorting_operations_returns_empty_page(client: TestClient) -> None:
    response = client.get("/api/v1/sorting-operations")

    assert response.status_code == 200
    assert response.json() == {
        "operations": [],
        "total": 0,
        "limit": 50,
        "offset": 0,
    }


def test_sorting_operations_returns_newest_first_with_barcode(
    client: TestClient,
) -> None:
    assert client.post("/api/v1/start").status_code == 200
    process_item(client, "ITEM-001", "SKU-111111", "A")
    process_item(client, "ITEM-002", "SKU-222222", "Z")

    response = client.get("/api/v1/sorting-operations")

    assert response.status_code == 200
    body = response.json()
    assert body["total"] == 2
    assert body["offset"] == 0
    assert [operation["item_id"] for operation in body["operations"]] == [
        "ITEM-002",
        "ITEM-001",
    ]
    newest = body["operations"][0]
    assert newest["barcode"] == "SKU-222222"
    assert newest["requested_zone"] == "Z"
    assert newest["assigned_zone"] == "REJECT"
    assert newest["result"] == "rejected"
    assert newest["processed_at"]
    oldest = body["operations"][1]
    assert oldest["barcode"] == "SKU-111111"
    assert oldest["result"] == "sorted"


def test_sorting_operations_supports_pagination(
    client: TestClient,
    test_session_factory: sessionmaker[Session],
) -> None:
    seed_history(test_session_factory)

    response = client.get(
        "/api/v1/sorting-operations",
        params={"limit": 1, "offset": 1},
    )

    assert response.status_code == 200
    body = response.json()
    assert body["total"] == 3
    assert body["limit"] == 1
    assert body["offset"] == 1
    assert [operation["item_id"] for operation in body["operations"]] == [
        "ITEM-002"
    ]


@pytest.mark.parametrize(
    ("query", "field"),
    [
        ("limit=0", "limit"),
        ("limit=201", "limit"),
        ("offset=-1", "offset"),
    ],
)
def test_sorting_operations_rejects_invalid_pagination(
    client: TestClient,
    query: str,
    field: str,
) -> None:
    response = client.get(f"/api/v1/sorting-operations?{query}")

    assert response.status_code == 422
    assert response.json()["code"] == "validation_error"
    assert response.json()["field"] == field


def test_sorting_operations_filters_by_fields(
    client: TestClient,
    test_session_factory: sessionmaker[Session],
) -> None:
    seed_history(test_session_factory)

    response = client.get(
        "/api/v1/sorting-operations",
        params={"item_id": "ITEM-001"},
    )
    assert response.json()["total"] == 1
    assert response.json()["operations"][0]["item_id"] == "ITEM-001"

    response = client.get(
        "/api/v1/sorting-operations",
        params={"barcode": "aaa"},
    )
    assert response.json()["total"] == 2
    assert [
        operation["item_id"] for operation in response.json()["operations"]
    ] == ["ITEM-003", "ITEM-001"]

    response = client.get(
        "/api/v1/sorting-operations",
        params={"result": "sorted"},
    )
    assert response.json()["total"] == 2

    response = client.get(
        "/api/v1/sorting-operations",
        params={"requested_zone": "A"},
    )
    assert response.json()["total"] == 1
    assert response.json()["operations"][0]["item_id"] == "ITEM-001"

    response = client.get(
        "/api/v1/sorting-operations",
        params={"assigned_zone": "REJECT"},
    )
    assert response.json()["total"] == 1
    assert response.json()["operations"][0]["item_id"] == "ITEM-002"

    response = client.get(
        "/api/v1/sorting-operations",
        params={"result": "sorted", "requested_zone": "A"},
    )
    assert response.json()["total"] == 1
    assert response.json()["operations"][0]["item_id"] == "ITEM-001"

    response = client.get(
        "/api/v1/sorting-operations",
        params={"barcode": "%"},
    )
    assert response.json()["total"] == 0

    response = client.get(
        "/api/v1/sorting-operations",
        params={"barcode": "_"},
    )
    assert response.json()["total"] == 0

    response = client.get(
        "/api/v1/sorting-operations",
        params={"barcode": "' OR 1=1 --"},
    )
    assert response.json()["total"] == 0


def test_sorting_operations_filters_by_date_range(
    client: TestClient,
    test_session_factory: sessionmaker[Session],
) -> None:
    seed_history(test_session_factory)

    response = client.get(
        "/api/v1/sorting-operations",
        params={"processed_from": "2026-12-07T11:00:00+00:00"},
    )
    assert response.json()["total"] == 2
    assert [
        operation["item_id"] for operation in response.json()["operations"]
    ] == ["ITEM-003", "ITEM-002"]

    response = client.get(
        "/api/v1/sorting-operations",
        params={"processed_to": "2026-12-07T11:00:00+00:00"},
    )
    assert response.json()["total"] == 1
    assert response.json()["operations"][0]["item_id"] == "ITEM-001"

    response = client.get(
        "/api/v1/sorting-operations",
        params={
            "processed_from": "2026-12-07T10:00:00+00:00",
            "processed_to": "2026-12-07T12:00:00+00:00",
        },
    )
    assert response.json()["total"] == 2
    assert [
        operation["item_id"] for operation in response.json()["operations"]
    ] == ["ITEM-002", "ITEM-001"]


@pytest.mark.parametrize("parameter", ["processed_from", "processed_to"])
def test_sorting_operations_requires_timezone_aware_timestamps(
    client: TestClient,
    parameter: str,
) -> None:
    response = client.get(
        "/api/v1/sorting-operations",
        params={parameter: "2026-12-07T10:00:00"},
    )

    assert response.status_code == 422
    assert response.json()["code"] == "validation_error"
    assert response.json()["field"] == parameter


@pytest.mark.parametrize(
    ("processed_from", "processed_to"),
    [
        ("2026-12-07T12:00:00+00:00", "2026-12-07T11:00:00+00:00"),
        ("2026-12-07T11:00:00+00:00", "2026-12-07T11:00:00+00:00"),
    ],
)
def test_sorting_operations_rejects_invalid_date_range(
    client: TestClient,
    processed_from: str,
    processed_to: str,
) -> None:
    response = client.get(
        "/api/v1/sorting-operations",
        params={
            "processed_from": processed_from,
            "processed_to": processed_to,
        },
    )

    assert response.status_code == 422
    assert response.json()["code"] == "validation_error"
    assert response.json()["field"] == "processed_from"
    assert "earlier than" in response.json()["detail"]


def test_sorting_operations_rejects_invalid_result(
    client: TestClient,
) -> None:
    response = client.get(
        "/api/v1/sorting-operations",
        params={"result": "waiting"},
    )

    assert response.status_code == 422
    assert response.json()["code"] == "validation_error"
    assert response.json()["field"] == "result"


def test_item_operations_returns_structured_not_found(
    client: TestClient,
) -> None:
    response = client.get("/api/v1/items/MISSING/operations")

    assert response.status_code == 404
    assert response.json() == {
        "detail": "Warehouse item not found: MISSING",
        "code": "item_not_found",
        "field": "item_id",
    }


def test_item_operations_returns_empty_list_without_operations(
    client: TestClient,
) -> None:
    response = client.post(
        "/api/v1/items",
        json={
            "item_id": "ITEM-001",
            "barcode": "SKU-123456",
            "destination_zone": "A",
        },
    )
    assert response.status_code == 201

    history = client.get("/api/v1/items/ITEM-001/operations")

    assert history.status_code == 200
    assert history.json() == []


def test_item_operations_returns_chronological_history_with_barcode(
    client: TestClient,
    test_session_factory: sessionmaker[Session],
) -> None:
    response = client.post(
        "/api/v1/items",
        json={
            "item_id": "ITEM-001",
            "barcode": "SKU-123456",
            "destination_zone": "A",
        },
    )
    assert response.status_code == 201

    newest_at = datetime(2026, 12, 7, 10, 2, tzinfo=UTC)
    oldest_at = datetime(2026, 12, 7, 10, 0, tzinfo=UTC)
    middle_at = datetime(2026, 12, 7, 10, 1, tzinfo=UTC)

    with test_session_factory() as session:
        session.add_all(
            [
                SortingOperation(
                    item_id="ITEM-001",
                    requested_zone="A",
                    assigned_zone="B",
                    result="sorted",
                    processed_at=newest_at,
                ),
                SortingOperation(
                    item_id="ITEM-001",
                    requested_zone="A",
                    assigned_zone="A",
                    result="sorted",
                    processed_at=oldest_at,
                ),
                SortingOperation(
                    item_id="ITEM-001",
                    requested_zone="A",
                    assigned_zone="REJECT",
                    result="rejected",
                    processed_at=middle_at,
                ),
            ]
        )
        session.commit()

    history = client.get("/api/v1/items/ITEM-001/operations")

    assert history.status_code == 200
    operations = history.json()
    assert [operation["assigned_zone"] for operation in operations] == [
        "A",
        "REJECT",
        "B",
    ]
    assert [operation["barcode"] for operation in operations] == [
        "SKU-123456",
    ] * 3
    assert [operation["result"] for operation in operations] == [
        "sorted",
        "rejected",
        "sorted",
    ]


def test_openapi_history_routes_expose_contract(client: TestClient) -> None:
    paths = client.get("/openapi.json").json()["paths"]

    sorting_operations = paths["/api/v1/sorting-operations"]["get"]
    names = {
        parameter["name"]
        for parameter in sorting_operations["parameters"]
    }
    assert {
        "limit",
        "offset",
        "item_id",
        "barcode",
        "result",
        "requested_zone",
        "assigned_zone",
        "processed_from",
        "processed_to",
    } <= names
    validation_schema = sorting_operations["responses"]["422"]["content"][
        "application/json"
    ]["schema"]
    assert validation_schema == {"$ref": "#/components/schemas/ErrorResponse"}

    item_operations = paths["/api/v1/items/{item_id}/operations"]["get"]
    not_found_schema = item_operations["responses"]["404"]["content"][
        "application/json"
    ]["schema"]
    assert not_found_schema == {"$ref": "#/components/schemas/ErrorResponse"}


def test_step_processes_item_to_configured_zone(client: TestClient) -> None:
    assert client.post("/api/v1/start").status_code == 200
    client.post(
        "/api/v1/items",
        json={"item_id": "ITEM-001", "barcode": "SKU-123456", "destination_zone": "C"},
    )

    response = client.post("/api/v1/step")

    assert response.status_code == 200
    body = response.json()
    assert body["processed_item"]["status"] == "sorted"
    assert body["processed_item"]["assigned_zone"] == "C"
    assert body["status"]["processed_items"] == 1
    assert body["status"]["queue_size"] == 0


def test_unknown_zone_is_rejected(client: TestClient) -> None:
    client.post("/api/v1/start")
    client.post(
        "/api/v1/items",
        json={"item_id": "ITEM-001", "barcode": "SKU-123456", "destination_zone": "Z"},
    )

    response = client.post("/api/v1/step")

    assert response.status_code == 200
    assert response.json()["processed_item"]["status"] == "rejected"
    assert response.json()["processed_item"]["assigned_zone"] == "REJECT"


def test_step_requires_running_conveyor(client: TestClient) -> None:
    client.post(
        "/api/v1/items",
        json={"item_id": "ITEM-001", "barcode": "SKU-123456", "destination_zone": "A"},
    )

    response = client.post("/api/v1/step")

    assert response.status_code == 409
    assert response.json()["code"] == "invalid_state_transition"
    assert "Cannot advance simulation" in response.json()["detail"]


def test_duplicate_item_returns_conflict(client: TestClient) -> None:
    payload = {"item_id": "ITEM-001", "barcode": "SKU-123456", "destination_zone": "A"}
    assert client.post("/api/v1/items", json=payload).status_code == 201

    response = client.post("/api/v1/items", json=payload)

    assert response.status_code == 409
    assert response.json()["code"] == "duplicate_item_id"
    assert response.json()["field"] == "item_id"
    assert "Duplicate item_id" in response.json()["detail"]


def test_duplicate_item_with_different_barcode_returns_conflict(
    client: TestClient,
) -> None:
    first = {"item_id": "ITEM-001", "barcode": "SKU-111111", "destination_zone": "A"}
    second = {**first, "barcode": "SKU-222222"}
    assert client.post("/api/v1/items", json=first).status_code == 201

    response = client.post("/api/v1/items", json=second)

    assert response.status_code == 409
    assert response.json()["code"] == "duplicate_item_id"


def test_duplicate_barcode_is_allowed(
    client: TestClient,
    test_session_factory: sessionmaker[Session],
) -> None:
    first = {"item_id": "ITEM-001", "barcode": "SKU-123456", "destination_zone": "A"}
    second = {**first, "item_id": "ITEM-002"}
    assert client.post("/api/v1/items", json=first).status_code == 201
    assert client.post("/api/v1/items", json=second).status_code == 201

    with test_session_factory() as session:
        count = session.scalar(
            select(func.count())
            .select_from(WarehouseItemRecord)
            .where(WarehouseItemRecord.barcode == "SKU-123456")
        )

    assert count == 2


@pytest.mark.parametrize("barcode", ["SKU-123", "SKU-!!!!", "SKU-AB--CD"])
def test_invalid_barcode_is_accepted_and_rejected_by_simulator(
    client: TestClient,
    barcode: str,
) -> None:
    response = client.post(
        "/api/v1/items",
        json={
            "item_id": "ITEM-001",
            "barcode": barcode,
            "destination_zone": "A",
        },
    )

    assert response.status_code == 201
    assert response.json()["barcode"] == barcode
    assert response.json()["status"] == "waiting"
    assert client.get("/api/v1/items").json()["total"] == 1

    assert client.post("/api/v1/start").status_code == 200
    processed = client.post("/api/v1/step")

    assert processed.status_code == 200
    assert processed.json()["processed_item"]["status"] == "rejected"
    assert processed.json()["processed_item"]["assigned_zone"] == "REJECT"


@pytest.mark.parametrize(
    ("field", "value"),
    [
        ("barcode", ""),
        ("barcode", "A" * 129),
    ],
)
def test_barcode_length_is_still_validated(
    client: TestClient,
    field: str,
    value: str,
) -> None:
    response = client.post(
        "/api/v1/items",
        json={
            "item_id": "ITEM-001",
            "barcode": value,
            "destination_zone": "A",
        },
    )

    assert response.status_code == 422
    assert response.json()["code"] == "validation_error"
    assert response.json()["field"] == field


def test_queue_overflow_returns_conflict_and_jams_conveyor(client: TestClient) -> None:
    payload = {"barcode": "SKU-123456", "destination_zone": "A"}
    assert client.post("/api/v1/items", json={"item_id": "ITEM-001", **payload}).status_code == 201
    assert client.post("/api/v1/items", json={"item_id": "ITEM-002", **payload}).status_code == 201

    response = client.post("/api/v1/items", json={"item_id": "ITEM-003", **payload})

    assert response.status_code == 409
    assert response.json()["code"] == "queue_capacity_exceeded"
    assert client.get("/api/v1/status").json()["conveyor_state"] == "jammed"


def test_blank_fields_return_validation_error(client: TestClient) -> None:
    response = client.post(
        "/api/v1/items",
        json={"item_id": "   ", "barcode": "SKU-123456", "destination_zone": "A"},
    )

    assert response.status_code == 422
    assert response.json()["code"] == "validation_error"
    assert response.json()["field"] == "item_id"


def test_emergency_stop_blocks_step_until_reset_and_restart(client: TestClient) -> None:
    client.post("/api/v1/start")
    client.post(
        "/api/v1/items",
        json={"item_id": "ITEM-001", "barcode": "SKU-123456", "destination_zone": "A"},
    )

    stop = client.post("/api/v1/emergency-stop", json={"reason": "Test stop"})
    assert stop.status_code == 200
    assert stop.json()["conveyor_state"] == "emergency_stop"

    blocked = client.post("/api/v1/step")
    assert blocked.status_code == 409

    reset = client.post("/api/v1/reset-fault")
    assert reset.status_code == 200
    assert reset.json()["conveyor_state"] == "stopped"

    assert client.post("/api/v1/start").status_code == 200
    processed = client.post("/api/v1/step")
    assert processed.status_code == 200
    assert processed.json()["processed_item"]["status"] == "sorted"


def test_events_endpoint_returns_chronological_log(client: TestClient) -> None:
    client.post("/api/v1/start")
    client.post(
        "/api/v1/items",
        json={"item_id": "ITEM-001", "barcode": "SKU-123456", "destination_zone": "A"},
    )
    client.post("/api/v1/step")

    response = client.get("/api/v1/events")

    assert response.status_code == 200
    events = response.json()
    sequences = [event["sequence"] for event in events]
    assert sequences == sorted(sequences)
    assert {"conveyor_started", "item_queued", "item_sorted"} <= {
        event["event_type"] for event in events
    }


def test_events_endpoint_applies_since_sequence_and_limit(
    client: TestClient,
) -> None:
    client.post("/api/v1/start")
    client.post(
        "/api/v1/items",
        json={"item_id": "ITEM-001", "barcode": "SKU-123456", "destination_zone": "A"},
    )
    client.post("/api/v1/step")

    all_events = client.get("/api/v1/events?limit=1000").json()
    sequences = [event["sequence"] for event in all_events]
    assert len(sequences) >= 5
    assert sequences == sorted(sequences)

    latest = client.get("/api/v1/events?limit=2").json()
    assert [event["sequence"] for event in latest] == sequences[-2:]

    after = client.get(
        "/api/v1/events",
        params={"since_sequence": sequences[-3], "limit": 10},
    ).json()
    assert [event["sequence"] for event in after] == sequences[-2:]

    empty = client.get(
        "/api/v1/events",
        params={"since_sequence": sequences[-1]},
    ).json()
    assert empty == []


def test_step_with_empty_queue_returns_not_found(client: TestClient) -> None:
    client.post("/api/v1/start")

    response = client.post("/api/v1/step")

    assert response.status_code == 404
    assert response.json()["detail"] == "No items in queue"


@pytest.mark.parametrize(
    ("query", "field"),
    [
        ("limit=0", "limit"),
        ("since_sequence=-1", "since_sequence"),
    ],
)
def test_list_events_rejects_invalid_pagination(
    client: TestClient,
    query: str,
    field: str,
) -> None:
    response = client.get(f"/api/v1/events?{query}")

    assert response.status_code == 422
    assert response.json()["code"] == "validation_error"
    assert response.json()["field"] == field
