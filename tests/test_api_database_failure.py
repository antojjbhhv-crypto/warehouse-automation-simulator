from __future__ import annotations

from fastapi.testclient import TestClient
from sqlalchemy.exc import OperationalError

from warehouse_automation.api.main import create_app
from warehouse_automation.persistence.unit_of_work import UnitOfWork
from warehouse_automation.services import WarehouseService
from warehouse_automation.simulator.engine import WarehouseSimulator


def test_database_failure_is_not_masked() -> None:
    simulator = WarehouseSimulator(max_queue_size=2, valid_zones={"A", "B", "C"})

    def failing_factory() -> UnitOfWork:
        raise OperationalError("SELECT 1", {}, Exception("db down"))

    service = WarehouseService(simulator, unit_of_work_factory=failing_factory)
    application = create_app(service=service, restore_on_startup=False)

    with TestClient(application, raise_server_exceptions=False) as test_client:
        response = test_client.post(
            "/api/v1/items",
            json={
                "item_id": "ITEM-001",
                "barcode": "SKU-123456",
                "destination_zone": "A",
            },
        )

    assert response.status_code == 500
    assert service.get_status().pending_item_ids == ()
