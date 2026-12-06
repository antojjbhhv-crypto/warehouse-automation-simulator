"""Persistence operations for conveyor and equipment events."""

from __future__ import annotations

from sqlalchemy import select
from sqlalchemy.orm import Session

from warehouse_automation.persistence.models import ConveyorEvent


class EventsRepository:
    """Append-only access to conveyor and equipment events."""

    def __init__(self, session: Session) -> None:
        self._session = session

    def add(self, event: ConveyorEvent) -> ConveyorEvent:
        """Persist one event and flush to obtain its ID."""
        self._session.add(event)
        self._session.flush()
        return event

    def list_recent(self, limit: int = 100) -> list[ConveyorEvent]:
        """Return the most recent events, newest first."""
        if limit < 1:
            raise ValueError("limit must be at least 1")
        statement = (
            select(ConveyorEvent)
            .order_by(ConveyorEvent.occurred_at.desc(), ConveyorEvent.id.desc())
            .limit(limit)
        )
        return list(self._session.scalars(statement))