from __future__ import annotations

import pytest
from sqlalchemy import event, select
from sqlalchemy.orm import Session, sessionmaker

from warehouse_automation.domain.enums import ConveyorState, ItemState
from warehouse_automation.domain.models import (
    DuplicateItemError,
    ItemNotFoundError,
    QueueCapacityExceeded,
    WarehouseItem,
)
from warehouse_automation.persistence.models import (
    ConveyorEvent,
    EquipmentStatus,
    SimulationState,
    SortingOperation,
    WarehouseItemRecord,
)
from warehouse_automation.persistence.repositories.events import EventsRepository
from warehouse_automation.persistence.unit_of_work import UnitOfWork
from warehouse_automation.services import WarehouseService
from warehouse_automation.simulator.engine import WarehouseSimulator

pytestmark = pytest.mark.integration


def make_service(
    session_factory: sessionmaker[Session],
    *,
    max_queue_size: int = 5,
    valid_zones: frozenset[str] = frozenset({"A", "B", "C"}),
) -> WarehouseService:
    simulator = WarehouseSimulator(
        max_queue_size=max_queue_size,
        valid_zones=valid_zones,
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


class FailingCommitUnitOfWork(UnitOfWork):
    def __enter__(self) -> FailingCommitUnitOfWork:
        super().__enter__()
        event.listen(self.session, "before_commit", self._raise)
        return self

    @staticmethod
    def _raise(session: Session) -> None:
        raise RuntimeError("commit failed")


class ToggleCommitFailure:
    def __init__(self, session_factory: sessionmaker[Session]) -> None:
        self._session_factory = session_factory
        self.fail_commit = False

    def __call__(self) -> UnitOfWork:
        if self.fail_commit:
            return FailingCommitUnitOfWork(self._session_factory)
        return UnitOfWork(self._session_factory)


@pytest.fixture
def service(
    test_session_factory: sessionmaker[Session],
    clean_test_database: None,
) -> WarehouseService:
    return make_service(test_session_factory)


def test_restore_rebuilds_fifo_queue(
    service: WarehouseService,
    test_session_factory: sessionmaker[Session],
) -> None:
    service.add_item(make_item("ITEM-001", "A"))
    service.add_item(make_item("ITEM-002", "B"))

    restored = make_service(test_session_factory)
    restored.restore()

    status = restored.get_status()
    config = restored.get_config()
    assert status.pending_item_ids == ("ITEM-001", "ITEM-002")
    assert status.conveyor_state is ConveyorState.STOPPED
    assert config.valid_zones == ("A", "B", "C")
    assert config.max_queue_size == 5


def test_restore_moves_saved_running_conveyor_to_stopped(
    service: WarehouseService,
    test_session_factory: sessionmaker[Session],
) -> None:
    service.start()

    restored = make_service(test_session_factory)
    restored.restore()

    assert restored.get_status().conveyor_state is ConveyorState.STOPPED
    with test_session_factory() as session:
        state = session.get(SimulationState, 1)
        equipment = session.get(EquipmentStatus, "conveyor")
        assert state is not None
        assert state.state == ConveyorState.STOPPED.value
        assert equipment is not None
        assert equipment.state == ConveyorState.STOPPED.value


def test_restore_preserves_emergency_stop(
    service: WarehouseService,
    test_session_factory: sessionmaker[Session],
) -> None:
    service.emergency_stop(reason="Fire")

    restored = make_service(test_session_factory)
    restored.restore()

    assert restored.get_status().conveyor_state is ConveyorState.EMERGENCY_STOP
    with test_session_factory() as session:
        equipment = session.get(EquipmentStatus, "conveyor")
        assert equipment is not None
        assert equipment.state == ConveyorState.EMERGENCY_STOP.value

    restored.reset_fault()
    assert restored.get_status().conveyor_state is ConveyorState.STOPPED


def test_restore_preserves_jammed_state(
    test_session_factory: sessionmaker[Session],
    clean_test_database: None,
) -> None:
    service = make_service(test_session_factory, max_queue_size=1)
    service.add_item(make_item("ITEM-001"))
    with pytest.raises(QueueCapacityExceeded):
        service.add_item(make_item("ITEM-002"))

    restored = make_service(test_session_factory)
    restored.restore()

    assert restored.get_status().conveyor_state is ConveyorState.JAMMED


@pytest.mark.parametrize("zone", ["A", "Z"])
def test_restore_rejects_reused_completed_item_id(
    service: WarehouseService,
    test_session_factory: sessionmaker[Session],
    zone: str,
) -> None:
    service.add_item(make_item("ITEM-001", zone))
    service.start()
    processed = service.step()
    assert processed is not None

    restored = make_service(test_session_factory)
    restored.restore()

    assert restored.get_status().pending_item_ids == ()
    assert restored.get_status().processed_items == 1
    with pytest.raises(DuplicateItemError):
        restored.add_item(make_item("ITEM-001"))

    with test_session_factory() as session:
        records = session.scalars(
            select(WarehouseItemRecord).where(
                WarehouseItemRecord.item_id == "ITEM-001"
            )
        ).all()
        assert len(records) == 1


def test_add_item_persists_record(
    service: WarehouseService,
    test_session_factory: sessionmaker[Session],
) -> None:
    service.add_item(make_item("ITEM-001", "B"))

    with test_session_factory() as session:
        record = session.get(WarehouseItemRecord, "ITEM-001")
        assert record is not None
        assert record.status == ItemState.WAITING.value
        assert record.requested_zone == "B"
        assert record.assigned_zone is None
        assert record.queue_sequence is not None
        events = session.scalars(
            select(ConveyorEvent).where(
                ConveyorEvent.event_type == "item_queued"
            )
        ).all()
        assert len(events) == 1


def test_get_item_returns_persisted_view(
    service: WarehouseService,
) -> None:
    service.add_item(make_item("ITEM-001", "B"))

    item = service.get_item("ITEM-001")

    assert item.item_id == "ITEM-001"
    assert item.barcode == "SKU-ITEM-001"
    assert item.requested_zone == "B"
    assert item.status is ItemState.WAITING
    assert item.assigned_zone is None
    assert item.queue_sequence == 1
    assert item.created_at.tzinfo is not None


def test_get_item_reads_record_without_simulator_copy(
    service: WarehouseService,
    test_session_factory: sessionmaker[Session],
) -> None:
    with test_session_factory() as session:
        session.add(
            WarehouseItemRecord(
                item_id="DB-ONLY",
                barcode="SKU-DB-ONLY",
                requested_zone="A",
            )
        )
        session.commit()

    item = service.get_item("DB-ONLY")

    assert item.item_id == "DB-ONLY"
    assert item.status is ItemState.WAITING


def test_get_item_missing_raises_item_not_found(
    service: WarehouseService,
) -> None:
    with pytest.raises(ItemNotFoundError):
        service.get_item("missing")


def test_get_item_reads_sorted_status(
    service: WarehouseService,
) -> None:
    service.add_item(make_item("ITEM-001", "A"))
    service.start()
    service.step()

    item = service.get_item("ITEM-001")

    assert item.status is ItemState.SORTED
    assert item.assigned_zone == "A"


def test_duplicate_item_does_not_change_engine(service: WarehouseService) -> None:
    service.add_item(make_item("ITEM-001"))
    before_status = service.get_status()
    before_events = service.list_events(limit=1000)

    with pytest.raises(DuplicateItemError):
        service.add_item(make_item("ITEM-001", "B"))

    assert service.get_status() == before_status
    assert service.list_events(limit=1000) == before_events


def test_successful_sort_saves_item_operation_and_event(
    service: WarehouseService,
    test_session_factory: sessionmaker[Session],
) -> None:
    service.add_item(make_item("ITEM-001"))
    service.start()
    processed = service.step()

    assert processed is not None
    assert processed.state is ItemState.SORTED
    with test_session_factory() as session:
        record = session.get(WarehouseItemRecord, "ITEM-001")
        assert record is not None
        assert record.status == ItemState.SORTED.value
        assert record.assigned_zone == "A"

        operation = session.scalars(
            select(SortingOperation).where(
                SortingOperation.item_id == "ITEM-001"
            )
        ).one()
        assert operation.result == ItemState.SORTED.value
        assert operation.assigned_zone == "A"

        event = session.scalars(
            select(ConveyorEvent).where(
                ConveyorEvent.event_type == "item_sorted"
            )
        ).one()
        assert event.id is not None


def test_event_failure_rolls_back_transaction_and_restores_memory(
    service: WarehouseService,
    test_session_factory: sessionmaker[Session],
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    service.add_item(make_item("ITEM-001"))
    service.start()
    before_status = service.get_status()
    before_events = service.list_events(limit=1000)

    def failing_add(self, event: ConveyorEvent) -> ConveyorEvent:
        raise RuntimeError("event write failed")

    monkeypatch.setattr(EventsRepository, "add", failing_add)

    with pytest.raises(RuntimeError, match="event write failed"):
        service.step()

    assert service.get_status() == before_status
    assert service.list_events(limit=1000) == before_events
    with test_session_factory() as session:
        record = session.get(WarehouseItemRecord, "ITEM-001")
        assert record is not None
        assert record.status == ItemState.WAITING.value
        assert record.assigned_zone is None
        operations = session.scalars(
            select(SortingOperation).where(
                SortingOperation.item_id == "ITEM-001"
            )
        ).all()
        assert operations == []
        sorted_events = session.scalars(
            select(ConveyorEvent).where(
                ConveyorEvent.event_type == "item_sorted"
            )
        ).all()
        assert sorted_events == []


def test_zone_c_is_sorted(
    service: WarehouseService,
    test_session_factory: sessionmaker[Session],
) -> None:
    service.add_item(make_item("ITEM-003", "C"))
    service.start()
    service.step()

    with test_session_factory() as session:
        record = session.get(WarehouseItemRecord, "ITEM-003")
        assert record is not None
        assert record.status == ItemState.SORTED.value
        assert record.assigned_zone == "C"


def test_successful_operations_clear_pending_event_buffer(
    service: WarehouseService,
) -> None:
    service.add_item(make_item("ITEM-001"))
    assert service._simulator.events == []

    service.start()
    assert service._simulator.events == []


def test_failed_event_write_does_not_skip_sequence(
    service: WarehouseService,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    service.add_item(make_item("ITEM-001"))
    service.start()
    before = service.list_events(limit=1000)
    next_sequence = before[-1].sequence + 1

    def failing_add(
        self: EventsRepository,
        event: ConveyorEvent,
    ) -> ConveyorEvent:
        raise RuntimeError("event write failed")

    with monkeypatch.context() as patch:
        patch.setattr(EventsRepository, "add", failing_add)
        with pytest.raises(RuntimeError, match="event write failed"):
            service.step()

    assert service.list_events(limit=1000) == before
    assert service._simulator.events == []

    service.step()
    events = service.list_events(limit=1000)
    assert events[len(before)].sequence == next_sequence


def test_empty_step_persists_tick_and_restores_it(
    service: WarehouseService,
    test_session_factory: sessionmaker[Session],
) -> None:
    service.start()
    before_tick = service.get_status().tick

    assert service.step() is None

    after_status = service.get_status()
    assert after_status.tick == before_tick + 1

    with test_session_factory() as session:
        state = session.get(SimulationState, 1)
        assert state is not None
        assert state.tick == after_status.tick

    restored = make_service(test_session_factory)
    restored.restore()

    assert restored.get_status().tick == after_status.tick


def test_commit_failure_rolls_back_and_restores_memory(
    test_session_factory: sessionmaker[Session],
    clean_test_database: None,
) -> None:
    simulator = WarehouseSimulator(max_queue_size=5, valid_zones={"A", "B", "C"})
    factory = ToggleCommitFailure(test_session_factory)
    service = WarehouseService(simulator, unit_of_work_factory=factory)
    service.add_item(make_item("ITEM-001"))
    service.start()
    before_status = service.get_status()
    before_events = service.list_events(limit=1000)

    factory.fail_commit = True
    with pytest.raises(RuntimeError, match="commit failed"):
        service.step()

    factory.fail_commit = False
    assert service.get_status() == before_status
    assert service.list_events(limit=1000) == before_events
    with test_session_factory() as session:
        record = session.get(WarehouseItemRecord, "ITEM-001")
        assert record is not None
        assert record.status == ItemState.WAITING.value
        assert record.assigned_zone is None
        operations = session.scalars(
            select(SortingOperation).where(
                SortingOperation.item_id == "ITEM-001"
            )
        ).all()
        assert operations == []
        sorted_events = session.scalars(
            select(ConveyorEvent).where(
                ConveyorEvent.event_type == "item_sorted"
            )
        ).all()
        assert sorted_events == []