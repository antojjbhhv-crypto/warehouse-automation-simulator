"""Persistence operations for conveyor and equipment events."""

from __future__ import annotations

from sqlalchemy import func, select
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
            .order_by(
                ConveyorEvent.occurred_at.desc(),
                ConveyorEvent.id.desc(),
            )
            .limit(limit)
        )
        return list(self._session.scalars(statement))

    def list_all(self) -> list[ConveyorEvent]:
        """Return every event in simulator sequence order."""
        statement = select(ConveyorEvent).order_by(ConveyorEvent.sequence.asc())
        return list(self._session.scalars(statement))

    def list_after(
        self,
        *,
        since_sequence: int,
        limit: int,
    ) -> list[ConveyorEvent]:
        """Return the latest events after a sequence, oldest first.

        The query selects the newest matching rows to preserve the API's
        ``since_sequence`` plus ``limit`` semantics, then reverses them for the
        response.
        """
        if since_sequence < 0:
            raise ValueError("since_sequence must not be negative")
        if limit < 1:
            raise ValueError("limit must be at least 1")

        statement = (
            select(ConveyorEvent)
            .where(ConveyorEvent.sequence > since_sequence)
            .order_by(ConveyorEvent.sequence.desc())
            .limit(limit)
        )
        return list(reversed(list(self._session.scalars(statement))))

    def max_sequence(self) -> int:
        """Return the highest persisted event sequence, or zero."""
        value = self._session.scalar(select(func.max(ConveyorEvent.sequence)))
        return int(value or 0)

    def max_tick(self) -> int:
        """Return the highest persisted event tick, or zero."""
        value = self._session.scalar(select(func.max(ConveyorEvent.tick)))
        return int(value or 0)
