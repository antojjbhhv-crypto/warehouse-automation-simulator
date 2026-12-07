"""Persistence operations for sorting results and operation history."""

from __future__ import annotations

from dataclasses import dataclass
from datetime import datetime

from sqlalchemy import func, select
from sqlalchemy.orm import Session

from warehouse_automation.persistence.models import (
    SortingOperation,
    WarehouseItemRecord,
)

DEFAULT_OPERATION_LIMIT = 50
MAX_OPERATION_LIMIT = 200


@dataclass(frozen=True, slots=True)
class OperationEntry:
    """One sorting operation joined with the barcode of its item."""

    id: int
    item_id: str
    barcode: str
    requested_zone: str
    assigned_zone: str
    result: str
    processed_at: datetime


class OperationsRepository:
    """Read and write access to sorting operation history."""

    def __init__(self, session: Session) -> None:
        self._session = session

    def add(self, operation: SortingOperation) -> SortingOperation:
        """Persist one sorting operation and flush to obtain its ID."""
        self._session.add(operation)
        self._session.flush()
        return operation

    def list_by_item(self, item_id: str) -> list[SortingOperation]:
        """Return all operations for one item in chronological order."""
        statement = (
            select(SortingOperation)
            .where(SortingOperation.item_id == item_id)
            .order_by(SortingOperation.processed_at.asc(), SortingOperation.id.asc())
        )
        return list(self._session.scalars(statement))

    def list_recent(self, limit: int = 100) -> list[SortingOperation]:
        """Return the most recent operations, newest first."""
        if limit < 1:
            raise ValueError("limit must be at least 1")
        statement = (
            select(SortingOperation)
            .order_by(
                SortingOperation.processed_at.desc(),
                SortingOperation.id.desc(),
            )
            .limit(limit)
        )
        return list(self._session.scalars(statement))

    def list_page(
        self,
        *,
        limit: int = DEFAULT_OPERATION_LIMIT,
    ) -> tuple[list[OperationEntry], int]:
        """Return the most recent operations, newest first, and total count."""
        if not 1 <= limit <= MAX_OPERATION_LIMIT:
            raise ValueError(f"limit must be between 1 and {MAX_OPERATION_LIMIT}")

        total = int(
            self._session.scalar(select(func.count()).select_from(SortingOperation))
            or 0
        )
        statement = (
            select(SortingOperation, WarehouseItemRecord.barcode)
            .join(
                WarehouseItemRecord,
                WarehouseItemRecord.item_id == SortingOperation.item_id,
            )
            .order_by(
                SortingOperation.processed_at.desc(),
                SortingOperation.id.desc(),
            )
            .limit(limit)
        )
        rows = self._session.execute(statement).all()
        return [
            self._entry(operation, barcode)
            for operation, barcode in rows
        ], total

    def list_for_item(self, item_id: str) -> list[OperationEntry]:
        """Return all operations for one item in chronological order."""
        statement = (
            select(SortingOperation, WarehouseItemRecord.barcode)
            .join(
                WarehouseItemRecord,
                WarehouseItemRecord.item_id == SortingOperation.item_id,
            )
            .where(SortingOperation.item_id == item_id)
            .order_by(
                SortingOperation.processed_at.asc(),
                SortingOperation.id.asc(),
            )
        )
        rows = self._session.execute(statement).all()
        return [
            self._entry(operation, barcode)
            for operation, barcode in rows
        ]

    @staticmethod
    def _entry(operation: SortingOperation, barcode: str) -> OperationEntry:
        return OperationEntry(
            id=operation.id,
            item_id=operation.item_id,
            barcode=barcode,
            requested_zone=operation.requested_zone,
            assigned_zone=operation.assigned_zone,
            result=operation.result,
            processed_at=operation.processed_at,
        )
