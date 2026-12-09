"""Deterministic, discrete-step conveyor and sorting simulation.

This is a software-only educational model. It does not connect to or control
real PLCs, motors, sensors, or industrial equipment.
"""

from collections import deque
from collections.abc import Iterable
from copy import deepcopy
from dataclasses import dataclass

from warehouse_automation.domain.barcode import is_valid_barcode
from warehouse_automation.domain.enums import ConveyorState, EventType, ItemState
from warehouse_automation.domain.models import (
    Conveyor,
    DuplicateItemError,
    InvalidStateTransition,
    QueueCapacityExceeded,
    SimulationEvent,
    WarehouseItem,
)


@dataclass(frozen=True, slots=True)
class SimulatorSnapshot:
    """Detached copy of simulator state used for compensation on DB errors."""

    valid_zones: frozenset[str]
    conveyor: Conveyor
    queue: tuple[str, ...]
    items: dict[str, WarehouseItem]
    events: tuple[SimulationEvent, ...]
    tick: int
    sequence: int


class WarehouseSimulator:
    """Simulate a single conveyor with a barcode scan and sorting lanes."""

    VALID_ZONES = frozenset({"A", "B"})

    def __init__(
        self,
        *,
        max_queue_size: int = 5,
        valid_zones: Iterable[str] | None = None,
    ) -> None:
        if max_queue_size < 1:
            raise ValueError("max_queue_size must be at least 1")
        self.valid_zones = self._normalize_valid_zones(valid_zones)
        self.conveyor = Conveyor(max_queue_size=max_queue_size)
        self._queue: deque[str] = deque()
        self.items: dict[str, WarehouseItem] = {}
        self.events: list[SimulationEvent] = []
        self.tick = 0
        self._sequence = 0

    @classmethod
    def _normalize_valid_zones(
        cls, valid_zones: Iterable[str] | None
    ) -> frozenset[str]:
        """Validate configured lane names, falling back to the A/B defaults."""
        if valid_zones is None:
            return cls.VALID_ZONES
        if isinstance(valid_zones, str):
            raise TypeError(
                "valid_zones must be an iterable of zone names, not a string"
            )

        normalized: set[str] = set()
        for zone in valid_zones:
            if not isinstance(zone, str) or not zone.strip():
                raise ValueError("each valid zone must be a non-empty string")
            normalized.add(zone.strip())
        if not normalized:
            raise ValueError("valid_zones must contain at least one zone")
        return frozenset(normalized)

    def snapshot(self) -> SimulatorSnapshot:
        """Return a detached copy of the current simulator state."""
        return SimulatorSnapshot(
            valid_zones=frozenset(self.valid_zones),
            conveyor=deepcopy(self.conveyor),
            queue=tuple(self._queue),
            items=deepcopy(self.items),
            events=tuple(deepcopy(self.events)),
            tick=self.tick,
            sequence=self._sequence,
        )

    def restore(self, snapshot: SimulatorSnapshot) -> None:
        """Replace the current state with a previously captured snapshot."""
        self.valid_zones = frozenset(snapshot.valid_zones)
        self.conveyor = deepcopy(snapshot.conveyor)
        self._queue = deque(snapshot.queue)
        self.items = deepcopy(snapshot.items)
        self.events = list(deepcopy(snapshot.events))
        self.tick = snapshot.tick
        self._sequence = snapshot.sequence

    def clear_events(self) -> None:
        """Discard pending events after they are safely committed."""
        self.events.clear()

    @property
    def pending_item_ids(self) -> tuple[str, ...]:
        """Return a read-only snapshot of item IDs waiting on the conveyor."""
        return tuple(self._queue)

    def start(self) -> None:
        if self.conveyor.state is not ConveyorState.STOPPED:
            raise InvalidStateTransition(
                f"Cannot start conveyor while state is '{self.conveyor.state.value}'"
            )
        self.conveyor.state = ConveyorState.RUNNING
        self._record(EventType.CONVEYOR_STARTED, "Conveyor started")

    def stop(self) -> None:
        if self.conveyor.state is not ConveyorState.RUNNING:
            raise InvalidStateTransition(
                f"Cannot stop conveyor while state is '{self.conveyor.state.value}'"
            )
        self.conveyor.state = ConveyorState.STOPPED
        self._record(EventType.CONVEYOR_STOPPED, "Conveyor stopped")

    def emergency_stop(self, *, reason: str = "Emergency stop activated") -> None:
        if self.conveyor.state is ConveyorState.EMERGENCY_STOP:
            raise InvalidStateTransition("Emergency stop is already active")
        self.conveyor.state = ConveyorState.EMERGENCY_STOP
        self._record(EventType.EMERGENCY_STOP, reason)

    def reset_fault(self) -> None:
        if self.conveyor.state not in {
            ConveyorState.JAMMED,
            ConveyorState.EMERGENCY_STOP,
        }:
            raise InvalidStateTransition("There is no active fault to reset")
        self.conveyor.state = ConveyorState.STOPPED
        self._record(EventType.FAULT_RESET, "Fault reset; conveyor is stopped")

    def add_item(self, item: WarehouseItem) -> None:
        if item.item_id in self.items:
            raise DuplicateItemError(f"Duplicate item_id: {item.item_id}")
        if item.state is not ItemState.WAITING:
            raise ValueError("New items must have state WAITING")

        if len(self._queue) >= self.conveyor.max_queue_size:
            self.conveyor.state = ConveyorState.JAMMED
            self._record(
                EventType.JAM_DETECTED,
                "Queue capacity exceeded; conveyor moved to JAMMED state",
                item_id=item.item_id,
                details={"queue_size": len(self._queue)},
            )
            raise QueueCapacityExceeded("Conveyor queue is full; reset the fault before continuing")

        self.items[item.item_id] = item
        self._queue.append(item.item_id)
        self._record(
            EventType.ITEM_QUEUED,
            f"Item {item.item_id} entered the queue",
            item_id=item.item_id,
            details={"destination_zone": item.destination_zone},
        )

    def step(self) -> WarehouseItem | None:
        """Advance the simulation by one tick and process at most one item."""
        if self.conveyor.state is not ConveyorState.RUNNING:
            raise InvalidStateTransition(
                f"Cannot advance simulation while state is '{self.conveyor.state.value}'"
            )
        self.tick += 1
        if not self._queue:
            return None

        item_id = self._queue.popleft()
        item = self.items[item_id]
        self._record(
            EventType.SENSOR_TRIGGERED,
            "Photoelectric sensor detected an item at the scan point",
            item_id=item_id,
            details={"tick": self.tick},
        )

        barcode_valid = is_valid_barcode(item.barcode)
        self._record(
            EventType.ITEM_SCANNED,
            "Barcode scanned" if barcode_valid else "Barcode scan failed",
            item_id=item_id,
            details={"barcode_valid": barcode_valid, "barcode": item.barcode},
        )

        if barcode_valid and item.destination_zone in self.valid_zones:
            item.state = ItemState.SORTED
            item.assigned_zone = item.destination_zone
            self.conveyor.processed_items += 1
            self._record(
                EventType.ITEM_SORTED,
                f"Item routed to sorting lane {item.destination_zone}",
                item_id=item_id,
                details={"assigned_zone": item.assigned_zone},
            )
        else:
            item.state = ItemState.REJECTED
            item.assigned_zone = "REJECT"
            self.conveyor.processed_items += 1
            self._record(
                EventType.ITEM_REJECTED,
                "Item sent to reject lane because barcode or destination is invalid",
                item_id=item_id,
                details={"assigned_zone": "REJECT"},
            )
        return item

    def run_until_idle(self) -> list[WarehouseItem]:
        """Process all queued items. The caller must start the conveyor first."""
        processed: list[WarehouseItem] = []
        while self._queue:
            result = self.step()
            if result is not None:
                processed.append(result)
        return processed

    def _record(
        self,
        event_type: EventType,
        message: str,
        *,
        item_id: str | None = None,
        details: dict[str, object] | None = None,
    ) -> None:
        self._sequence += 1
        self.events.append(
            SimulationEvent(
                sequence=self._sequence,
                tick=self.tick,
                event_type=event_type,
                message=message,
                item_id=item_id,
                details=details or {},
            )
        )
