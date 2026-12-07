"""Persistence operations for warehouse items."""

from __future__ import annotations

from dataclasses import dataclass

from sqlalchemy import func, or_, select
from sqlalchemy.orm import Session
from sqlalchemy.sql.elements import ColumnElement

from warehouse_automation.domain.enums import ItemState
from warehouse_automation.persistence.models import WarehouseItemRecord

DEFAULT_PAGE_LIMIT = 50
MAX_PAGE_LIMIT = 200


@dataclass(frozen=True, slots=True)
class ItemFilters:
    """Optional filters for warehouse item queries."""

    q: str | None = None
    status: ItemState | None = None
    requested_zone: str | None = None
    assigned_zone: str | None = None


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

    def list_page(
        self,
        *,
        limit: int = DEFAULT_PAGE_LIMIT,
        offset: int = 0,
        filters: ItemFilters | None = None,
    ) -> tuple[list[WarehouseItemRecord], int]:
        """Return one filtered page of items and the total match count."""
        if not 1 <= limit <= MAX_PAGE_LIMIT:
            raise ValueError(f"limit must be between 1 and {MAX_PAGE_LIMIT}")
        if offset < 0:
            raise ValueError("offset must not be negative")

        conditions = self._conditions(filters or ItemFilters())

        count_statement = select(func.count()).select_from(WarehouseItemRecord)
        if conditions:
            count_statement = count_statement.where(*conditions)
        total = int(self._session.scalar(count_statement) or 0)

        statement = select(WarehouseItemRecord)
        if conditions:
            statement = statement.where(*conditions)
        statement = (
            statement.order_by(WarehouseItemRecord.queue_sequence.asc())
            .limit(limit)
            .offset(offset)
        )
        return list(self._session.scalars(statement)), total

    @staticmethod
    def _conditions(filters: ItemFilters) -> list[ColumnElement[bool]]:
        conditions: list[ColumnElement[bool]] = []
        query = (filters.q or "").strip()

        if query:
            pattern = ItemsRepository._contains_pattern(query)
            conditions.append(
                or_(
                    WarehouseItemRecord.item_id.ilike(pattern, escape="\\"),
                    WarehouseItemRecord.barcode.ilike(pattern, escape="\\"),
                )
            )
        if filters.status is not None:
            conditions.append(WarehouseItemRecord.status == filters.status.value)
        if filters.requested_zone is not None:
            conditions.append(
                WarehouseItemRecord.requested_zone == filters.requested_zone
            )
        if filters.assigned_zone is not None:
            conditions.append(
                WarehouseItemRecord.assigned_zone == filters.assigned_zone
            )

        return conditions

    @staticmethod
    def _contains_pattern(value: str) -> str:
        escaped = (
            value.replace("\\", "\\\\")
            .replace("%", "\\%")
            .replace("_", "\\_")
        )
        return f"%{escaped}%"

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
