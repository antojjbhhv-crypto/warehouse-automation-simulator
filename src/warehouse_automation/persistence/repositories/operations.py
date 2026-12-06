"""Persistence operations for sorting results and operation history."""

from __future__ import annotations

from sqlalchemy import select
from sqlalchemy.orm import Session

from warehouse_automation.persistence.models import SortingOperation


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