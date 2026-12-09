from __future__ import annotations

import pytest
from fastapi.testclient import TestClient
from sqlalchemy.orm import Session, sessionmaker

from warehouse_automation.api.main import create_app
from warehouse_automation.domain.models import WarehouseItem
from warehouse_automation.persistence.unit_of_work import UnitOfWork
from warehouse_automation.services import WarehouseService
from warehouse_automation.simulator.engine import WarehouseSimulator

pytestmark = pytest.mark.integration


def make_service(session_factory: sessionmaker[Session]) -> WarehouseService:
    simulator = WarehouseSimulator(
        max_queue_size=5,
        valid_zones=frozenset({"A", "B", "C"}),
    )

    return WarehouseService(
        simulator,
        unit_of_work_factory=lambda: UnitOfWork(session_factory),
    )


def make_item(item_id: str, zone: str = "A") -> WarehouseItem:
    return WarehouseItem(
        item_id=item_id,
        barcode=f"SKU-{item_id}",
        destination_zone=zone,
    )


def test_api_restore_on_startup_rebuilds_queue(
    test_session_factory: sessionmaker[Session],
    clean_test_database: None,
) -> None:
    service = make_service(test_session_factory)
    service.add_item(make_item("ITEM-001"))
    service.add_item(make_item("ITEM-002", "B"))
    service.start()

    restored = make_service(test_session_factory)
    application = create_app(service=restored, restore_on_startup=True)

    with TestClient(application) as client:
        response = client.get("/api/v1/status")

        assert response.status_code == 200
        payload = response.json()
        assert payload["conveyor_state"] == "stopped"
        assert payload["queue_size"] == 2
        assert payload["pending_item_ids"] == ["ITEM-001", "ITEM-002"]

        item = client.get("/api/v1/items/ITEM-001")

        assert item.status_code == 200
        assert item.json()["status"] == "waiting"


def test_api_restore_on_startup_preserves_events_tick_and_sequence(
    test_session_factory: sessionmaker[Session],
    clean_test_database: None,
) -> None:
    service = make_service(test_session_factory)
    service.add_item(make_item("ITEM-001"))
    service.start()
    service.step()

    before = service.list_events(limit=1000)
    before_sequences = [event.sequence for event in before]
    before_tick = service.get_status().tick
    assert before_sequences == sorted(before_sequences)
    assert before_tick == 1

    restored = make_service(test_session_factory)
    application = create_app(service=restored, restore_on_startup=True)

    with TestClient(application) as client:
        response = client.get("/api/v1/events?limit=1000")

        assert response.status_code == 200
        events = response.json()
        assert [event["sequence"] for event in events] == before_sequences
        assert client.get("/api/v1/status").json()["tick"] == before_tick

    restored.start()
    next_events = restored.list_events(limit=1000)
    assert next_events[-1].sequence == before_sequences[-1] + 1


def test_api_restore_on_startup_preserves_emergency_stop(
    test_session_factory: sessionmaker[Session],
    clean_test_database: None,
) -> None:
    service = make_service(test_session_factory)
    service.emergency_stop(reason="Fire")

    restored = make_service(test_session_factory)
    application = create_app(service=restored, restore_on_startup=True)

    with TestClient(application) as client:
        status = client.get("/api/v1/status")

        assert status.status_code == 200
        assert status.json()["conveyor_state"] == "emergency_stop"

        reset = client.post("/api/v1/reset-fault")

        assert reset.status_code == 200
        assert reset.json()["conveyor_state"] == "stopped"
