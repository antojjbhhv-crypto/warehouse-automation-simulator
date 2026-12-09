from __future__ import annotations

import pytest
from sqlalchemy import text
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session

from warehouse_automation.api.main import DEFAULT_API_VALID_ZONES
from warehouse_automation.domain.enums import ConveyorState
from warehouse_automation.persistence.models import (
    ConveyorEvent,
    EquipmentStatus,
    SimulationState,
    WarehouseItemRecord,
)

pytestmark = pytest.mark.integration


def test_initial_state_matches_api_defaults(db_session: Session) -> None:
    state = db_session.get(SimulationState, 1)

    assert state is not None
    assert state.state == ConveyorState.STOPPED.value
    assert set(state.valid_zones) == set(DEFAULT_API_VALID_ZONES)
    assert state.max_queue_size == 5


def test_simulation_state_rejects_second_row(db_session: Session) -> None:
    with pytest.raises(IntegrityError):
        with db_session.begin_nested():
            db_session.add(
                SimulationState(
                    id=2,
                    state=ConveyorState.STOPPED.value,
                    valid_zones=["A"],
                    max_queue_size=5,
                )
            )
            db_session.flush()


def test_equipment_status_accepts_every_domain_state(db_session: Session) -> None:
    for index, state in enumerate(ConveyorState):
        with db_session.begin_nested():
            db_session.add(
                EquipmentStatus(
                    component_name=f"component-{index}",
                    state=state.value,
                )
            )
            db_session.flush()


def test_equipment_status_rejects_unknown_state(db_session: Session) -> None:
    with pytest.raises(IntegrityError):
        with db_session.begin_nested():
            db_session.add(
                EquipmentStatus(component_name="component-fault", state="fault")
            )
            db_session.flush()


def test_equipment_state_constraint_matches_domain(db_session: Session) -> None:
    definition = db_session.execute(
        text(
            "SELECT pg_get_constraintdef(oid) FROM pg_constraint "
            "WHERE conname = 'ck_equipment_status_state'"
        )
    ).scalar_one()

    for state in ConveyorState:
        assert f"'{state.value}'" in definition
    assert "'fault'" not in definition


def test_queue_sequence_is_generated_by_database(db_session: Session) -> None:
    first = WarehouseItemRecord(
        item_id="SEQ-001",
        barcode="SKU-000001",
        requested_zone="A",
    )
    second = WarehouseItemRecord(
        item_id="SEQ-002",
        barcode="SKU-000002",
        requested_zone="B",
    )
    db_session.add_all([first, second])
    db_session.flush()
    db_session.refresh(first)
    db_session.refresh(second)

    assert first.queue_sequence is not None
    assert second.queue_sequence is not None
    assert second.queue_sequence > first.queue_sequence


def test_queue_sequence_has_database_default_and_not_null(
    db_session: Session,
) -> None:
    nullable = db_session.execute(
        text(
            "SELECT is_nullable FROM information_schema.columns "
            "WHERE table_name = 'warehouse_items' "
            "AND column_name = 'queue_sequence'"
        )
    ).scalar_one()
    assert nullable == "NO"

    sequence_name = db_session.execute(
        text("SELECT to_regclass('public.warehouse_queue_sequence')")
    ).scalar_one()
    assert sequence_name == "warehouse_queue_sequence"

    sequence_value = db_session.execute(
        text(
            "INSERT INTO warehouse_items "
            "(item_id, barcode, requested_zone, status) "
            "VALUES ('RAW-001', 'SKU-RAW-001', 'A', 'waiting') "
            "RETURNING queue_sequence"
        )
    ).scalar_one()
    assert isinstance(sequence_value, int)


def test_valid_zones_column_default_matches_api(db_session: Session) -> None:
    column_default = db_session.execute(
        text(
            "SELECT column_default FROM information_schema.columns "
            "WHERE table_name = 'simulation_state' "
            "AND column_name = 'valid_zones'"
        )
    ).scalar_one()

    assert column_default is not None
    for zone in DEFAULT_API_VALID_ZONES:
        assert f'"{zone}"' in column_default


def test_conveyor_events_has_persistent_fields(db_session: Session) -> None:
    columns = {
        row.column_name: row.is_nullable
        for row in db_session.execute(
            text(
                "SELECT column_name, is_nullable "
                "FROM information_schema.columns "
                "WHERE table_name = 'conveyor_events'"
            )
        )
    }

    assert columns["sequence"] == "NO"
    assert columns["tick"] == "NO"
    assert columns["item_id"] == "YES"
    assert columns["details"] == "NO"

    index_definition = db_session.execute(
        text(
            "SELECT indexdef FROM pg_indexes "
            "WHERE indexname = 'ix_conveyor_events_sequence'"
        )
    ).scalar_one()
    assert "UNIQUE" in index_definition


def test_event_sequence_is_unique(db_session: Session) -> None:
    with pytest.raises(IntegrityError):
        with db_session.begin_nested():
            db_session.add(
                ConveyorEvent(
                    sequence=1000,
                    tick=1,
                    event_type="item_sorted",
                    severity="INFO",
                    message="first",
                )
            )
            db_session.flush()
            db_session.add(
                ConveyorEvent(
                    sequence=1000,
                    tick=1,
                    event_type="item_sorted",
                    severity="INFO",
                    message="duplicate",
                )
            )
            db_session.flush()


def test_simulation_state_tick_defaults_to_zero(db_session: Session) -> None:
    tick = db_session.execute(
        text(
            "SELECT tick FROM simulation_state WHERE id = 1"
        )
    ).scalar_one()

    assert tick == 0