import pytest

from warehouse_automation.domain.enums import ConveyorState, EventType, ItemState
from warehouse_automation.domain.models import (
    InvalidStateTransition,
    QueueCapacityExceeded,
    WarehouseItem,
)
from warehouse_automation.simulator.engine import WarehouseSimulator


def test_valid_item_is_sorted_to_requested_zone() -> None:
    simulator = WarehouseSimulator()
    item = WarehouseItem("ITEM-001", "SKU-123456", "A")
    simulator.add_item(item)
    simulator.start()

    result = simulator.step()

    assert result is item
    assert item.state is ItemState.SORTED
    assert item.assigned_zone == "A"
    assert simulator.conveyor.processed_items == 1


def test_invalid_barcode_is_sent_to_reject_lane() -> None:
    simulator = WarehouseSimulator()
    item = WarehouseItem("ITEM-002", "BAD-CODE", "A")
    simulator.add_item(item)
    simulator.start()

    simulator.step()

    assert item.state is ItemState.REJECTED
    assert item.assigned_zone == "REJECT"


def test_unknown_destination_is_rejected() -> None:
    simulator = WarehouseSimulator()
    item = WarehouseItem("ITEM-003", "SKU-123456", "C")
    simulator.add_item(item)
    simulator.start()

    simulator.step()

    assert item.state is ItemState.REJECTED
    assert item.assigned_zone == "REJECT"


def test_duplicate_item_id_is_not_allowed() -> None:
    simulator = WarehouseSimulator()
    simulator.add_item(WarehouseItem("ITEM-001", "SKU-123456", "A"))

    with pytest.raises(ValueError, match="Duplicate item_id"):
        simulator.add_item(WarehouseItem("ITEM-001", "SKU-999999", "B"))


def test_queue_overflow_activates_jam_fault() -> None:
    simulator = WarehouseSimulator(max_queue_size=1)
    simulator.add_item(WarehouseItem("ITEM-001", "SKU-123456", "A"))

    with pytest.raises(QueueCapacityExceeded):
        simulator.add_item(WarehouseItem("ITEM-002", "SKU-654321", "B"))

    assert simulator.conveyor.state is ConveyorState.JAMMED
    assert simulator.events[-1].event_type is EventType.JAM_DETECTED


def test_fault_reset_returns_conveyor_to_stopped_state() -> None:
    simulator = WarehouseSimulator()
    simulator.emergency_stop(reason="Test emergency")

    simulator.reset_fault()

    assert simulator.conveyor.state is ConveyorState.STOPPED
    assert simulator.events[-1].event_type is EventType.FAULT_RESET


def test_cannot_process_items_while_conveyor_is_stopped() -> None:
    simulator = WarehouseSimulator()
    simulator.add_item(WarehouseItem("ITEM-001", "SKU-123456", "A"))

    with pytest.raises(InvalidStateTransition, match="Cannot advance simulation"):
        simulator.step()


def test_run_until_idle_processes_items_fifo() -> None:
    simulator = WarehouseSimulator()
    first = WarehouseItem("ITEM-001", "SKU-123456", "A")
    second = WarehouseItem("ITEM-002", "SKU-654321", "B")
    simulator.add_item(first)
    simulator.add_item(second)
    simulator.start()

    processed = simulator.run_until_idle()

    assert [item.item_id for item in processed] == ["ITEM-001", "ITEM-002"]
    assert simulator.pending_item_ids == ()
    assert simulator.conveyor.processed_items == 2


def test_event_sequences_are_strictly_increasing() -> None:
    simulator = WarehouseSimulator()
    simulator.add_item(WarehouseItem("ITEM-001", "SKU-123456", "A"))
    simulator.start()
    simulator.step()

    sequences = [event.sequence for event in simulator.events]
    assert sequences == list(range(1, len(sequences) + 1))


def test_emergency_stop_blocks_processing_until_reset_and_restart() -> None:
    simulator = WarehouseSimulator()
    item = WarehouseItem("ITEM-001", "SKU-123456", "A")
    simulator.add_item(item)
    simulator.start()
    simulator.emergency_stop()

    with pytest.raises(InvalidStateTransition):
        simulator.step()

    simulator.reset_fault()
    simulator.start()
    simulator.step()

    assert item.state is ItemState.SORTED


def test_default_valid_zones_are_a_and_b() -> None:
    simulator = WarehouseSimulator()

    assert simulator.valid_zones == frozenset({"A", "B"})


def test_configured_zone_c_is_sorted() -> None:
    simulator = WarehouseSimulator(valid_zones={"A", "B", "C"})
    item = WarehouseItem("ITEM-010", "SKU-123456", "C")
    simulator.add_item(item)
    simulator.start()

    simulator.step()

    assert item.state is ItemState.SORTED
    assert item.assigned_zone == "C"


def test_configured_zones_replace_defaults() -> None:
    simulator = WarehouseSimulator(valid_zones={"C"})
    item = WarehouseItem("ITEM-011", "SKU-123456", "A")
    simulator.add_item(item)
    simulator.start()

    simulator.step()

    assert item.state is ItemState.REJECTED
    assert item.assigned_zone == "REJECT"


def test_valid_zones_are_trimmed_and_deduplicated() -> None:
    simulator = WarehouseSimulator(valid_zones={" A ", "A", "B"})

    assert simulator.valid_zones == frozenset({"A", "B"})


def test_empty_valid_zones_are_rejected() -> None:
    with pytest.raises(ValueError, match="at least one zone"):
        WarehouseSimulator(valid_zones=set())


def test_valid_zones_must_be_an_iterable_of_strings() -> None:
    with pytest.raises(TypeError, match="not a string"):
        WarehouseSimulator(valid_zones="AB")

    with pytest.raises(ValueError, match="non-empty string"):
        WarehouseSimulator(valid_zones={"A", ""})


def test_snapshot_and_restore_roll_back_memory_state() -> None:
    simulator = WarehouseSimulator()
    item = WarehouseItem("ITEM-001", "SKU-123456", "A")
    simulator.add_item(item)
    simulator.start()
    snapshot = simulator.snapshot()

    simulator.step()

    assert item.state is ItemState.SORTED
    assert simulator.pending_item_ids == ()

    simulator.restore(snapshot)

    restored = simulator.items["ITEM-001"]
    assert restored is not item
    assert restored.state is ItemState.WAITING
    assert restored.assigned_zone is None
    assert simulator.pending_item_ids == ("ITEM-001",)
    assert simulator.conveyor.state is ConveyorState.RUNNING
    assert simulator.conveyor.processed_items == 0
    assert simulator.tick == 0
    assert len(simulator.events) == 2
