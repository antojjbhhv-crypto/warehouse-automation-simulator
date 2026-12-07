"""Small domain objects. They intentionally contain no database or web framework code."""

from dataclasses import dataclass, field
from typing import Any

from warehouse_automation.domain.enums import ConveyorState, EventType, ItemState


@dataclass(slots=True)
class WarehouseItem:
    item_id: str
    barcode: str
    destination_zone: str
    state: ItemState = ItemState.WAITING
    assigned_zone: str | None = None


@dataclass(slots=True, frozen=True)
class SimulationEvent:
    sequence: int
    tick: int
    event_type: EventType
    message: str
    item_id: str | None = None
    details: dict[str, Any] = field(default_factory=dict)


@dataclass(slots=True)
class Conveyor:
    state: ConveyorState = ConveyorState.STOPPED
    max_queue_size: int = 5
    processed_items: int = 0


class InvalidStateTransition(ValueError):
    """Raised when a conveyor command is not valid for its current state."""


class QueueCapacityExceeded(RuntimeError):
    """Raised when the item queue reaches the configured capacity."""


class DuplicateItemError(ValueError):
    """Raised when an item ID is already registered in the simulator."""


class ItemNotFoundError(LookupError):
    """Raised when a warehouse item does not exist."""

    def __init__(self, item_id: str) -> None:
        self.item_id = item_id
        super().__init__(f"Warehouse item not found: {item_id}")
