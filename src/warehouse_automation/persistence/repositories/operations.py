"""Persistence operations for sorting results and operation history."""

from __future__ import annotations

from dataclasses import dataclass
from datetime import datetime

from sqlalchemy import func, select
from sqlalchemy.orm import Session
from sqlalchemy.sql.elements import ColumnElement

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


@dataclass(frozen=True, slots=True)
class OperationFilters:
    """Optional filters for sorting operation history."""

    item_id: str | None = None
    barcode: str | None = None
    result: str | None = None
    requested_zone: str | None = None
    assigned_zone: str | None = None
    processed_from: datetime | None = None
    processed_to: datetime | None = None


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
        offset: int = 0,
        filters: OperationFilters | None = None,
    ) -> tuple[list[OperationEntry], int]:
        """Return one filtered page of operations, newest first, and total."""
        if not 1 <= limit <= MAX_OPERATION_LIMIT:
            raise ValueError(f"limit must be between 1 and {MAX_OPERATION_LIMIT}")
        if offset < 0:
            raise ValueError("offset must not be negative")

        conditions = self._conditions(filters or OperationFilters())
        count_statement = (
            select(func.count())
            .select_from(SortingOperation)
            .join(
                WarehouseItemRecord,
                WarehouseItemRecord.item_id == SortingOperation.item_id,
            )
        )
        if conditions:
            count_statement = count_statement.where(*conditions)
        total = int(self._session.scalar(count_statement) or 0)

        statement = select(SortingOperation, WarehouseItemRecord.barcode).join(
            WarehouseItemRecord,
            WarehouseItemRecord.item_id == SortingOperation.item_id,
        )
        if conditions:
            statement = statement.where(*conditions)
        statement = (
            statement.order_by(
                SortingOperation.processed_at.desc(),
                SortingOperation.id.desc(),
            )
            .limit(limit)
            .offset(offset)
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
    def _conditions(filters: OperationFilters) -> list[ColumnElement[bool]]:
        conditions: list[ColumnElement[bool]] = []

        if filters.item_id is not None:
            conditions.append(SortingOperation.item_id == filters.item_id)
        if filters.barcode is not None:
            pattern = OperationsRepository._contains_pattern(filters.barcode)
            conditions.append(
                WarehouseItemRecord.barcode.ilike(pattern, escape="\\")
            )
        if filters.result is not None:
            conditions.append(SortingOperation.result == filters.result)
        if filters.requested_zone is not None:
            conditions.append(
                SortingOperation.requested_zone == filters.requested_zone
            )
        if filters.assigned_zone is not None:
            conditions.append(
                SortingOperation.assigned_zone == filters.assigned_zone
            )
        if filters.processed_from is not None:
            conditions.append(
                SortingOperation.processed_at >= filters.processed_from
            )
        if filters.processed_to is not None:
            conditions.append(
                SortingOperation.processed_at < filters.processed_to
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
