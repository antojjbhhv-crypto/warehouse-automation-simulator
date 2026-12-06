"""Persistence operations for warehouse items."""

from __future__ import annotations

from sqlalchemy import select
from sqlalchemy.orm import Session

from warehouse_automation.domain.enums import ItemState
from warehouse_automation.persistence.models import WarehouseItemRecord


class ItemsRepository:
    """Read and write access to warehouse items."""

    def __init__(self, session: Session) -> None:
        self._session = session

    def add(self, item: WarehouseItemRecord) -> WarehouseItemRecord:
        """Persist a new item and flush to obtain its queue sequence."""
        self._session.add(item)
        self._session.flush()
        return item

    def get_by_id(self, item_id: str) -> WarehouseItemRecord | None:
        """Return the item with the given ID, or ``None``."""
        return self._session.get(WarehouseItemRecord, item_id)

    def get_next_waiting(self) -> WarehouseItemRecord | None:
        """Return the oldest waiting item in FIFO order, or ``None``."""
        statement = (
            select(WarehouseItemRecord)
            .where(WarehouseItemRecord.status == ItemState.WAITING.value)
            .order_by(WarehouseItemRecord.queue_sequence.asc())
            .limit(1)
        )
        return self._session.scalars(statement).first()

    def list_all(self) -> list[WarehouseItemRecord]:
        """Return all items ordered by FIFO sequence."""
        statement = select(WarehouseItemRecord).order_by(
            WarehouseItemRecord.queue_sequence.asc()
        )
        return list(self._session.scalars(statement))

    def list_waiting(self) -> list[WarehouseItemRecord]:
        """Return all waiting items in FIFO order."""
        statement = (
            select(WarehouseItemRecord)
            .where(WarehouseItemRecord.status == ItemState.WAITING.value)
            .order_by(WarehouseItemRecord.queue_sequence.asc())
        )
        return list(self._session.scalars(statement))

    def update_status(
        self,
        item_id: str,
        status: str,
        *,
        assigned_zone: str | None = None,
        clear_assigned_zone: bool = False,
    ) -> WarehouseItemRecord:
        """Update the item status and optional assigned zone."""
        item = self.get_by_id(item_id)
        if item is None:
            raise LookupError(f"Warehouse item not found: {item_id}")
        item.status = status
        if clear_assigned_zone:
            item.assigned_zone = None
        elif assigned_zone is not None:
            item.assigned_zone = assigned_zone
        self._session.flush()
        return item