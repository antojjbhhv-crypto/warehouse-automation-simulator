from __future__ import annotations

from datetime import UTC, datetime

import pytest
from sqlalchemy import text
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session

from warehouse_automation.domain.enums import ConveyorState, EventType, ItemState
from warehouse_automation.persistence.models import (
    ConveyorEvent,
    EquipmentStatus,
    SortingOperation,
    WarehouseItemRecord,
)
from warehouse_automation.persistence.repositories import (
    EventsRepository,
    ItemFilters,
    ItemsRepository,
    OperationFilters,
    OperationsRepository,
    StateRepository,
)

pytestmark = pytest.mark.integration


@pytest.fixture
def clean_db_session(db_session: Session) -> Session:
    db_session.execute(text("DELETE FROM sorting_operations"))
    db_session.execute(text("DELETE FROM conveyor_events"))
    db_session.execute(text("DELETE FROM warehouse_items"))
    db_session.execute(text("DELETE FROM equipment_status"))
    return db_session


def make_item(
    item_id: str,
    zone: str = "A",
    barcode: str | None = None,
) -> WarehouseItemRecord:
    return WarehouseItemRecord(
        item_id=item_id,
        barcode=barcode or f"SKU-{item_id}",
        requested_zone=zone,
    )


def make_operation(
    item_id: str,
    *,
    result: str = ItemState.SORTED.value,
    requested_zone: str = "A",
    assigned_zone: str = "A",
    processed_at: datetime | None = None,
) -> SortingOperation:
    operation = SortingOperation(
        item_id=item_id,
        requested_zone=requested_zone,
        assigned_zone=assigned_zone,
        result=result,
    )
    if processed_at is not None:
        operation.processed_at = processed_at
    return operation


def make_event(
    message: str,
    *,
    sequence: int,
    tick: int = 0,
    item_id: str | None = None,
    details: dict[str, object] | None = None,
) -> ConveyorEvent:
    return ConveyorEvent(
        sequence=sequence,
        tick=tick,
        event_type=EventType.ITEM_SORTED.value,
        severity="INFO",
        message=message,
        item_id=item_id,
        details=details or {},
    )


def test_items_repository_adds_and_reads_item(clean_db_session: Session) -> None:
    repo = ItemsRepository(clean_db_session)

    item = repo.add(make_item("ITEM-001"))

    assert item.queue_sequence is not None
    assert repo.get_by_id("ITEM-001") is item
    assert repo.get_by_id("missing") is None


def test_items_repository_rejects_duplicate_id(clean_db_session: Session) -> None:
    repo = ItemsRepository(clean_db_session)
    item = repo.add(make_item("ITEM-001"))
    clean_db_session.expunge(item)

    with pytest.raises(IntegrityError):
        with clean_db_session.begin_nested():
            repo.add(make_item("ITEM-001"))


def test_items_repository_returns_next_waiting_in_fifo_order(
    clean_db_session: Session,
) -> None:
    repo = ItemsRepository(clean_db_session)
    first = repo.add(make_item("ITEM-001"))
    second = repo.add(make_item("ITEM-002"))
    repo.add(make_item("ITEM-003"))
    repo.update_status(first.item_id, ItemState.SORTED.value, assigned_zone="A")

    next_item = repo.get_next_waiting()

    assert next_item is not None
    assert next_item.item_id == second.item_id


def test_items_repository_returns_none_without_waiting_items(
    clean_db_session: Session,
) -> None:
    repo = ItemsRepository(clean_db_session)
    item = repo.add(make_item("ITEM-001"))
    repo.update_status(item.item_id, ItemState.SORTED.value, assigned_zone="A")

    assert repo.get_next_waiting() is None


def test_items_repository_paginates_in_fifo_order(
    clean_db_session: Session,
) -> None:
    repo = ItemsRepository(clean_db_session)
    repo.add(make_item("ITEM-001"))
    repo.add(make_item("ITEM-002"))
    repo.add(make_item("ITEM-003"))

    first_page, first_total = repo.list_page(limit=2, offset=0)
    second_page, second_total = repo.list_page(limit=2, offset=2)

    assert first_total == second_total == 3
    assert [item.item_id for item in first_page] == ["ITEM-001", "ITEM-002"]
    assert [item.item_id for item in second_page] == ["ITEM-003"]


def test_items_repository_filters_by_query_status_and_zone(
    clean_db_session: Session,
) -> None:
    repo = ItemsRepository(clean_db_session)
    repo.add(make_item("ITEM-001", "A"))
    repo.add(make_item("ITEM-002", "B"))
    repo.add(make_item("ITEM-003", "A"))
    repo.update_status("ITEM-002", ItemState.SORTED.value, assigned_zone="B")

    records, total = repo.list_page(
        filters=ItemFilters(
            q="item-00",
            status=ItemState.WAITING,
            requested_zone="A",
        )
    )

    assert total == 2
    assert [item.item_id for item in records] == ["ITEM-001", "ITEM-003"]

    assigned, assigned_total = repo.list_page(
        filters=ItemFilters(assigned_zone="B")
    )

    assert assigned_total == 1
    assert [item.item_id for item in assigned] == ["ITEM-002"]


@pytest.mark.parametrize(("limit", "offset"), [(0, 0), (201, 0), (50, -1)])
def test_items_repository_rejects_invalid_pagination(
    clean_db_session: Session,
    limit: int,
    offset: int,
) -> None:
    repo = ItemsRepository(clean_db_session)

    with pytest.raises(ValueError):
        repo.list_page(limit=limit, offset=offset)


def test_items_repository_updates_status_and_zone(clean_db_session: Session) -> None:
    repo = ItemsRepository(clean_db_session)
    item = repo.add(make_item("ITEM-001"))

    updated = repo.update_status(
        item.item_id,
        ItemState.REJECTED.value,
        assigned_zone="REJECT",
    )

    assert updated.status == ItemState.REJECTED.value
    assert updated.assigned_zone == "REJECT"


def test_items_repository_clears_assigned_zone(clean_db_session: Session) -> None:
    repo = ItemsRepository(clean_db_session)
    item = repo.add(make_item("ITEM-001"))
    repo.update_status(item.item_id, ItemState.SORTED.value, assigned_zone="A")

    updated = repo.update_status(
        item.item_id,
        ItemState.WAITING.value,
        assigned_zone="B",
        clear_assigned_zone=True,
    )

    assert updated.assigned_zone is None


def test_items_repository_update_missing_raises_lookup_error(
    clean_db_session: Session,
) -> None:
    repo = ItemsRepository(clean_db_session)

    with pytest.raises(LookupError):
        repo.update_status("missing", ItemState.SORTED.value)


def test_operations_repository_adds_and_lists_by_item(
    clean_db_session: Session,
) -> None:
    items = ItemsRepository(clean_db_session)
    operations = OperationsRepository(clean_db_session)
    items.add(make_item("ITEM-001"))
    items.add(make_item("ITEM-002"))

    first = operations.add(make_operation("ITEM-001"))
    second = operations.add(
        make_operation(
            "ITEM-001",
            result=ItemState.REJECTED.value,
            assigned_zone="REJECT",
        )
    )
    third = operations.add(make_operation("ITEM-002"))

    assert first.id is not None
    assert [operation.id for operation in operations.list_by_item("ITEM-001")] == [
        first.id,
        second.id,
    ]
    assert [operation.id for operation in operations.list_by_item("ITEM-002")] == [
        third.id
    ]


def test_operations_repository_lists_recent_newest_first(
    clean_db_session: Session,
) -> None:
    items = ItemsRepository(clean_db_session)
    operations = OperationsRepository(clean_db_session)
    items.add(make_item("ITEM-001"))

    first = operations.add(make_operation("ITEM-001"))
    second = operations.add(make_operation("ITEM-001"))
    third = operations.add(make_operation("ITEM-001"))

    recent = operations.list_recent(limit=2)

    assert [operation.id for operation in recent] == [third.id, second.id]
    assert first.id is not None


def test_operations_repository_rejects_non_positive_limit(
    clean_db_session: Session,
) -> None:
    operations = OperationsRepository(clean_db_session)

    with pytest.raises(ValueError):
        operations.list_recent(limit=0)


def test_operations_repository_limits_with_barcode_newest_first(
    clean_db_session: Session,
) -> None:
    items = ItemsRepository(clean_db_session)
    operations = OperationsRepository(clean_db_session)
    items.add(make_item("ITEM-001"))
    items.add(make_item("ITEM-002"))

    operations.add(
        make_operation(
            "ITEM-001",
            processed_at=datetime(2026, 12, 7, 10, 0, tzinfo=UTC),
        )
    )
    second = operations.add(
        make_operation(
            "ITEM-002",
            processed_at=datetime(2026, 12, 7, 10, 1, tzinfo=UTC),
        )
    )
    third = operations.add(
        make_operation(
            "ITEM-001",
            result=ItemState.REJECTED.value,
            assigned_zone="REJECT",
            processed_at=datetime(2026, 12, 7, 10, 2, tzinfo=UTC),
        )
    )

    page, total = operations.list_page(limit=2)
    older_page, older_total = operations.list_page(limit=1, offset=1)

    assert total == older_total == 3
    assert [entry.id for entry in page] == [third.id, second.id]
    assert [entry.id for entry in older_page] == [second.id]
    assert page[0].item_id == "ITEM-001"
    assert page[0].barcode == "SKU-ITEM-001"
    assert page[0].result == ItemState.REJECTED.value
    assert page[0].assigned_zone == "REJECT"


def test_operations_repository_filters_by_fields(
    clean_db_session: Session,
) -> None:
    items = ItemsRepository(clean_db_session)
    operations = OperationsRepository(clean_db_session)
    items.add(make_item("ITEM-001", barcode="SKU-AAA-001"))
    items.add(make_item("ITEM-002", barcode="SKU-BBB-002"))
    items.add(make_item("ITEM-003", barcode="SKU-AAA-003"))

    operations.add(
        make_operation(
            "ITEM-001",
            requested_zone="A",
            assigned_zone="A",
            processed_at=datetime(2026, 12, 7, 10, 0, tzinfo=UTC),
        )
    )
    operations.add(
        make_operation(
            "ITEM-002",
            result=ItemState.REJECTED.value,
            requested_zone="Z",
            assigned_zone="REJECT",
            processed_at=datetime(2026, 12, 7, 11, 0, tzinfo=UTC),
        )
    )
    operations.add(
        make_operation(
            "ITEM-003",
            requested_zone="B",
            assigned_zone="B",
            processed_at=datetime(2026, 12, 7, 12, 0, tzinfo=UTC),
        )
    )

    page, total = operations.list_page(
        filters=OperationFilters(item_id="ITEM-001")
    )
    assert total == 1
    assert [entry.item_id for entry in page] == ["ITEM-001"]

    page, total = operations.list_page(filters=OperationFilters(barcode="aaa"))
    assert total == 2
    assert [entry.item_id for entry in page] == ["ITEM-003", "ITEM-001"]

    page, total = operations.list_page(
        filters=OperationFilters(result=ItemState.SORTED.value)
    )
    assert total == 2
    assert [entry.item_id for entry in page] == ["ITEM-003", "ITEM-001"]

    page, total = operations.list_page(
        filters=OperationFilters(requested_zone="A")
    )
    assert total == 1
    assert page[0].item_id == "ITEM-001"

    page, total = operations.list_page(
        filters=OperationFilters(assigned_zone="REJECT")
    )
    assert total == 1
    assert page[0].item_id == "ITEM-002"

    page, total = operations.list_page(
        filters=OperationFilters(
            result=ItemState.SORTED.value,
            requested_zone="A",
        )
    )
    assert total == 1
    assert page[0].item_id == "ITEM-001"


def test_operations_repository_filters_by_date_range(
    clean_db_session: Session,
) -> None:
    items = ItemsRepository(clean_db_session)
    operations = OperationsRepository(clean_db_session)
    items.add(make_item("ITEM-001"))
    items.add(make_item("ITEM-002"))
    items.add(make_item("ITEM-003"))

    first = operations.add(
        make_operation(
            "ITEM-001",
            processed_at=datetime(2026, 12, 7, 10, 0, tzinfo=UTC),
        )
    )
    second = operations.add(
        make_operation(
            "ITEM-002",
            result=ItemState.REJECTED.value,
            assigned_zone="REJECT",
            processed_at=datetime(2026, 12, 7, 11, 0, tzinfo=UTC),
        )
    )
    third = operations.add(
        make_operation(
            "ITEM-003",
            processed_at=datetime(2026, 12, 7, 12, 0, tzinfo=UTC),
        )
    )

    from_page, from_total = operations.list_page(
        filters=OperationFilters(
            processed_from=datetime(2026, 12, 7, 11, 0, tzinfo=UTC)
        )
    )
    assert from_total == 2
    assert [entry.id for entry in from_page] == [third.id, second.id]

    to_page, to_total = operations.list_page(
        filters=OperationFilters(
            processed_to=datetime(2026, 12, 7, 11, 0, tzinfo=UTC)
        )
    )
    assert to_total == 1
    assert [entry.id for entry in to_page] == [first.id]

    range_page, range_total = operations.list_page(
        filters=OperationFilters(
            processed_from=datetime(2026, 12, 7, 10, 0, tzinfo=UTC),
            processed_to=datetime(2026, 12, 7, 12, 0, tzinfo=UTC),
        )
    )
    assert range_total == 2
    assert [entry.id for entry in range_page] == [second.id, first.id]


def test_operations_repository_escapes_barcode_wildcards(
    clean_db_session: Session,
) -> None:
    items = ItemsRepository(clean_db_session)
    operations = OperationsRepository(clean_db_session)
    items.add(make_item("ITEM-001", barcode="SKU-ITEM-001"))
    items.add(make_item("ITEM-002", barcode="SKU-100%_\\"))
    operations.add(make_operation("ITEM-001"))
    operations.add(make_operation("ITEM-002"))

    page, total = operations.list_page(filters=OperationFilters(barcode="%"))
    assert total == 1
    assert page[0].item_id == "ITEM-002"

    page, total = operations.list_page(filters=OperationFilters(barcode="_"))
    assert total == 1
    assert page[0].item_id == "ITEM-002"

    page, total = operations.list_page(filters=OperationFilters(barcode="\\"))
    assert total == 1
    assert page[0].item_id == "ITEM-002"

    page, total = operations.list_page(
        filters=OperationFilters(barcode="sku-item")
    )
    assert total == 1
    assert page[0].item_id == "ITEM-001"

    page, total = operations.list_page(
        filters=OperationFilters(barcode="' OR 1=1 --")
    )
    assert total == 0


def test_operations_repository_uses_id_as_descending_tie_breaker(
    clean_db_session: Session,
) -> None:
    items = ItemsRepository(clean_db_session)
    operations = OperationsRepository(clean_db_session)
    items.add(make_item("ITEM-001"))
    timestamp = datetime(2026, 12, 7, 10, 0, tzinfo=UTC)

    first = operations.add(make_operation("ITEM-001", processed_at=timestamp))
    second = operations.add(make_operation("ITEM-001", processed_at=timestamp))

    page, total = operations.list_page(limit=50)

    assert total == 2
    assert [entry.id for entry in page] == [second.id, first.id]


def test_operations_repository_lists_item_history_chronologically_with_barcode(
    clean_db_session: Session,
) -> None:
    items = ItemsRepository(clean_db_session)
    operations = OperationsRepository(clean_db_session)
    items.add(make_item("ITEM-001"))
    items.add(make_item("ITEM-002"))

    newest = operations.add(
        make_operation(
            "ITEM-001",
            processed_at=datetime(2026, 12, 7, 10, 2, tzinfo=UTC),
        )
    )
    oldest = operations.add(
        make_operation(
            "ITEM-001",
            processed_at=datetime(2026, 12, 7, 10, 0, tzinfo=UTC),
        )
    )
    middle = operations.add(
        make_operation(
            "ITEM-001",
            result=ItemState.REJECTED.value,
            assigned_zone="REJECT",
            processed_at=datetime(2026, 12, 7, 10, 1, tzinfo=UTC),
        )
    )
    other = operations.add(
        make_operation(
            "ITEM-002",
            processed_at=datetime(2026, 12, 7, 10, 0, tzinfo=UTC),
        )
    )

    history = operations.list_for_item("ITEM-001")

    assert [entry.id for entry in history] == [oldest.id, middle.id, newest.id]
    assert [entry.barcode for entry in history] == ["SKU-ITEM-001"] * 3
    assert [entry.assigned_zone for entry in history] == ["A", "REJECT", "A"]
    assert other.id is not None


@pytest.mark.parametrize(("limit", "offset"), [(0, 0), (201, 0), (50, -1)])
def test_operations_repository_rejects_invalid_pagination(
    clean_db_session: Session,
    limit: int,
    offset: int,
) -> None:
    operations = OperationsRepository(clean_db_session)

    with pytest.raises(ValueError):
        operations.list_page(limit=limit, offset=offset)


def test_events_repository_adds_and_lists_recent(
    clean_db_session: Session,
) -> None:
    repo = EventsRepository(clean_db_session)

    first = repo.add(make_event("first", sequence=1))
    second = repo.add(make_event("second", sequence=2))
    third = repo.add(make_event("third", sequence=3))

    recent = repo.list_recent(limit=2)

    assert first.id is not None
    assert [event.id for event in recent] == [third.id, second.id]


def test_events_repository_persists_full_event_payload(
    clean_db_session: Session,
) -> None:
    repo = EventsRepository(clean_db_session)

    repo.add(
        make_event(
            "full",
            sequence=7,
            tick=4,
            item_id="ITEM-001",
            details={"barcode_valid": False, "barcode": "SKU-!!!!"},
        )
    )

    loaded = repo.list_all()[0]
    assert loaded.sequence == 7
    assert loaded.tick == 4
    assert loaded.item_id == "ITEM-001"
    assert loaded.details == {
        "barcode_valid": False,
        "barcode": "SKU-!!!!",
    }
    assert repo.max_sequence() == 7
    assert repo.max_tick() == 4


def test_events_repository_list_after_returns_latest_in_sequence_order(
    clean_db_session: Session,
) -> None:
    repo = EventsRepository(clean_db_session)
    for sequence in range(1, 6):
        repo.add(
            make_event(
                f"event-{sequence}",
                sequence=sequence,
                tick=sequence - 1,
            )
        )

    assert [event.sequence for event in repo.list_all()] == [1, 2, 3, 4, 5]
    assert [event.sequence for event in repo.list_after(
        since_sequence=0,
        limit=2,
    )] == [4, 5]
    assert [event.sequence for event in repo.list_after(
        since_sequence=2,
        limit=2,
    )] == [4, 5]
    assert [event.sequence for event in repo.list_after(
        since_sequence=4,
        limit=2,
    )] == [5]
    assert repo.list_after(since_sequence=5, limit=2) == []
    assert repo.list_after(since_sequence=99, limit=2) == []


def test_events_repository_empty_maxima_are_zero(
    clean_db_session: Session,
) -> None:
    repo = EventsRepository(clean_db_session)

    assert repo.max_sequence() == 0
    assert repo.max_tick() == 0


@pytest.mark.parametrize(("since_sequence", "limit"), [(-1, 10), (0, 0)])
def test_events_repository_list_after_rejects_invalid_bounds(
    clean_db_session: Session,
    since_sequence: int,
    limit: int,
) -> None:
    repo = EventsRepository(clean_db_session)

    with pytest.raises(ValueError):
        repo.list_after(since_sequence=since_sequence, limit=limit)


def test_events_repository_rejects_non_positive_limit(
    clean_db_session: Session,
) -> None:
    repo = EventsRepository(clean_db_session)

    with pytest.raises(ValueError):
        repo.list_recent(limit=0)


def test_state_repository_reads_seeded_simulation_state(
    clean_db_session: Session,
) -> None:
    repo = StateRepository(clean_db_session)

    state = repo.get_simulation_state()

    assert state is not None
    assert state.id == 1
    assert set(state.valid_zones) == {"A", "B", "C"}
    assert state.max_queue_size == 5


def test_state_repository_saves_simulation_state(clean_db_session: Session) -> None:
    repo = StateRepository(clean_db_session)
    state = repo.get_simulation_state()
    assert state is not None

    state.state = ConveyorState.RUNNING.value
    state.valid_zones = ["A", "B"]
    state.max_queue_size = 7
    saved = repo.save_simulation_state(state)

    assert saved.state == ConveyorState.RUNNING.value
    clean_db_session.expire_all()
    reloaded = repo.get_simulation_state()
    assert reloaded is not None
    assert reloaded.state == ConveyorState.RUNNING.value
    assert reloaded.valid_zones == ["A", "B"]
    assert reloaded.max_queue_size == 7


def test_state_repository_saves_equipment_status(
    clean_db_session: Session,
) -> None:
    repo = StateRepository(clean_db_session)
    assert repo.get_equipment_status("conveyor") is None

    status = EquipmentStatus(
        component_name="conveyor",
        state=ConveyorState.RUNNING.value,
    )
    saved = repo.save_equipment_status(status)

    assert saved.state == ConveyorState.RUNNING.value
    clean_db_session.expire_all()
    reloaded = repo.get_equipment_status("conveyor")
    assert reloaded is not None
    assert reloaded.state == ConveyorState.RUNNING.value

    reloaded.state = ConveyorState.JAMMED.value
    repo.save_equipment_status(reloaded)
    clean_db_session.expire_all()
    persisted = repo.get_equipment_status("conveyor")
    assert persisted is not None
    assert persisted.state == ConveyorState.JAMMED.value